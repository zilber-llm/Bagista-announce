<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Norea\Announce\Jobs\SendConfirmation;
use Norea\Announce\Models\Subscriber;
use Norea\Announce\Services\CampaignService;
use Norea\Announce\Services\ComingSoon;
use Norea\Announce\Tests\TestCase;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Theme\Facades\Themes;
use Webkul\Theme\Themes as ThemeRegistry;

uses(TestCase::class);

it('only accepts announcements enabled, visible and assigned to the current storefront channel', function (string $exclusion) {
    Queue::fake();
    $product = $this->announcedProduct();

    if ($exclusion === 'channel') {
        $product->channels()->detach(core()->getCurrentChannel()->id);
    } else {
        $attribute = app(AttributeRepository::class)->findOneByField('code', $exclusion);
        $product->attribute_values()->where('attribute_id', $attribute->id)->update(['boolean_value' => false]);
    }

    $this->get(route('shop.product_or_category.index', $product->url_key))->assertNotFound();
    $this->postJson(route('shop.announce.notify'), [
        'product_id' => $product->id, 'email' => 'availability@example.test',
    ])->assertUnprocessable()->assertJsonValidationErrors('product_id');

    $this->assertDatabaseMissing('announce_subscribers', ['product_id' => $product->id, 'email' => 'availability@example.test']);
    Queue::assertNotPushed(SendConfirmation::class);
})->with(['status', 'visible_individually', 'channel']);

it('keeps an eligible inherited variant visible in the list and exact-product scoped for campaigns', function () {
    Queue::fake();
    $parent = $this->announcedProduct();
    $parent->update(['type' => 'configurable']);
    $child = $this->createSimpleProduct();
    $child->update(['parent_id' => $parent->id]);
    $hiddenChild = $this->createSimpleProduct();
    $hiddenChild->update(['parent_id' => $parent->id]);
    $visible = app(AttributeRepository::class)->findOneByField('code', 'visible_individually');
    $hiddenChild->attribute_values()->where('attribute_id', $visible->id)->update(['boolean_value' => false]);
    $this->postJson(route('shop.announce.notify'), [
        'product_id' => $hiddenChild->id, 'email' => 'hidden-child@example.test',
    ])->assertUnprocessable()->assertJsonValidationErrors('product_id');
    $this->assertDatabaseMissing('announce_subscribers', [
        'product_id' => $hiddenChild->id, 'email' => 'hidden-child@example.test',
    ]);

    $this->postJson(route('shop.announce.notify'), [
        'product_id' => $child->id, 'email' => 'child@example.test',
    ])->assertOk();
    $this->get(Queue::pushed(SendConfirmation::class)->first()->confirmUrl)->assertOk();

    $subscriber = Subscriber::where('product_id', $child->id)->where('email', 'child@example.test')->firstOrFail();
    $this->loginAsAdminWithPermissions(['marketing.announcements']);
    Themes::clearResolvedInstance(ThemeRegistry::class);
    app()->forgetInstance(ThemeRegistry::class);

    $cards = $this->get(route('admin.marketing.announcements.index'))
        ->assertOk()->viewData('cards')->getCollection()->keyBy(fn ($card) => $card['product']->id);
    expect($cards[$child->id]['pending'])->toBe(1)
        ->and($cards[$parent->id]['pending'])->toBe(0)
        ->and($cards[$hiddenChild->id]['pending'])->toBe(0);
    $this->getJson(route('admin.marketing.announcements.subscribers', $child->id), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertJsonPath('records.0.id', $subscriber->id);

    $campaign = app(CampaignService::class)->start([
        'product_id' => $child->id, 'subject' => 'Variant release', 'body' => 'Synthetic test.',
    ]);
    expect($campaign->total_recipients)->toBe(1);
    $this->assertDatabaseHas('announce_deliveries', ['campaign_id' => $campaign->id, 'subscriber_id' => $subscriber->id]);
});

it('permits a fresh double opt in immediately after unsubscribe without further confirmation duplicates', function () {
    Queue::fake();
    $product = $this->announcedProduct();
    $url = route('shop.announce.notify');
    $data = ['product_id' => $product->id, 'email' => 'renewed@example.test'];
    $this->postJson($url, $data)->assertOk();

    $subscriber = Subscriber::where('product_id', $product->id)->where('email', $data['email'])->firstOrFail();
    $old = Queue::pushed(SendConfirmation::class)->first()->confirmUrl;
    $this->get($old)->assertOk();

    $unsubscribe = URL::signedRoute('shop.announce.unsubscribe', ['subscriber' => $subscriber->id]);
    $this->get($unsubscribe)->assertOk();
    $this->postJson($url, $data)->assertOk()->assertJsonPath('message', trans('announce::app.shop.check-email'));
    expect($subscriber->fresh()->unsubscribed_at)->not->toBeNull();

    $this->get($unsubscribe)->assertOk();
    $this->postJson($url, $data)->assertOk();
    Queue::assertPushed(SendConfirmation::class, 2);

    $this->get($old)->assertForbidden();
    $new = Queue::pushed(SendConfirmation::class)->last()->confirmUrl;
    expect($new)->not->toBe($old);
    $this->get($new)->assertOk();
    expect($subscriber->fresh()->unsubscribed_at)->toBeNull();
    $this->postJson($url, $data)->assertTooManyRequests();
});

it('paginates announcement cards with a bounded number of product and announcement queries', function () {
    $this->loginAsAdminWithPermissions(['marketing.announcements']);
    $products = collect(range(1, 13))->map(fn () => $this->announcedProduct());

    DB::enableQueryLog();
    DB::flushQueryLog();
    $first = $this->get(route('admin.marketing.announcements.index'))->assertOk()->viewData('cards');
    $queries = collect(DB::getQueryLog())->filter(fn ($row) => preg_match('/select.*from `(?:products|product_attribute_values|announce_[a-z]+)`/i', $row['query']));
    DB::disableQueryLog();

    expect($first->total())->toBeGreaterThanOrEqual(13)
        ->and($first->count())->toBe(12)
        ->and($queries->count())->toBeLessThan(12);
    $page = $first->lastPage();
    $last = $this->get(route('admin.marketing.announcements.index', ['page' => $page]))->assertOk()->viewData('cards');
    expect($last->currentPage())->toBe($page)
        ->and($last->getCollection()->last()['product']->id)->toBe($products->last()->id);
});

it('returns only requested storefront announcement flags and bounds the card status collection', function () {
    $ordinary = $this->createSimpleProduct();
    $shown = $this->announcedProduct();
    $notRequested = $this->announcedProduct();
    $outsideChannel = $this->announcedProduct();
    $outsideChannel->channels()->detach(core()->getCurrentChannel()->id);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $card = Blade::render('<x-shop::products.card /> @stack("scripts")');
    $catalogQueries = collect(DB::getQueryLog())->filter(fn ($row) => preg_match('/select.*from `(?:products|product_attribute_values)`/i', $row['query']));
    DB::disableQueryLog();

    $route = 'shop.announce.card-status';
    expect($card)->toContain('requestCardStatus', json_encode(route($route), JSON_THROW_ON_ERROR))
        ->and($catalogQueries)->toBeEmpty();
    $this->getJson(route($route, ['ids' => [$ordinary->id, $shown->id, $outsideChannel->id]]))
        ->assertOk()->assertExactJson(['coming_soon_ids' => [$shown->id]])
        ->assertJsonMissing(['coming_soon_ids' => [$notRequested->id]]);
    $this->getJson(route($route, ['ids' => range(1, 101)]))
        ->assertUnprocessable()->assertJsonValidationErrors('ids');
});

it('serializes sparse and empty announcement IDs as JSON lists', function () {
    $status = Mockery::mock(ComingSoon::class);
    $this->app->instance(ComingSoon::class, $status);
    $status->shouldReceive('visibleAnnouncementIds')->with([126, 181])->once()->andReturn([2 => 126, 7 => 181]);
    $status->shouldReceive('visibleAnnouncementIds')->with([198])->once()->andReturn([]);

    foreach ([[126, 181], [198]] as $ids) {
        $json = $this->getJson(route('shop.announce.card-status', ['ids' => $ids]))->assertOk()->getContent();
        $result = json_decode($json, false, flags: JSON_THROW_ON_ERROR);
        expect($result->coming_soon_ids)->toBeArray()->toBe(count($ids) > 1 ? $ids : []);
    }
});

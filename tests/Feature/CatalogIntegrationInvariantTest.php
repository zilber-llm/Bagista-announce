<?php

use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Norea\Announce\Jobs\SendConfirmation;
use Norea\Announce\Services\CampaignService;
use Norea\Announce\Tests\Support\Sql;
use Norea\Announce\Tests\TestCase;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Core\Facades\Menu;
use Webkul\Core\Menu as NativeMenu;
use Webkul\Theme\Facades\Themes;
use Webkul\Theme\Themes as ThemeRegistry;

uses(TestCase::class);

it('maintains exact product identity from storefront subscription to admin list and campaign counts', function (bool $inherited) {
    Queue::fake();
    if ($inherited) {
        $parent = $this->announcedProduct();
        $parent->update(['type' => 'configurable']);
        $product = $this->createSimpleProduct();
        $product->update(['parent_id' => $parent->id]);
    } else {
        $parent = null;
        $product = $this->announcedProduct();
    }

    $this->postJson(route('shop.announce.notify'), ['product_id' => $product->id, 'email' => 'scope@example.test'])->assertOk();
    $this->get(Queue::pushed(SendConfirmation::class)->first()->confirmUrl)->assertOk();
    $this->loginAsAdminWithPermissions(['marketing.announcements']);
    Themes::clearResolvedInstance(ThemeRegistry::class);
    app()->forgetInstance(ThemeRegistry::class);
    $cards = $this->get(route('admin.marketing.announcements.index'))->assertOk()->viewData('cards');
    $items = collect($cards instanceof AbstractPaginator ? $cards->items() : $cards)->keyBy(fn ($card) => $card['product']->id);
    expect($items->has($product->id))->toBeTrue('Subscribed product missing from merchant listing');
    expect($items[$product->id]['pending'])->toBe(1);
    if ($parent) {
        expect($items[$parent->id]['pending'])->toBe(0);
    }
    $campaign = app(CampaignService::class)->start(['product_id' => $product->id, 'subject' => 'Synthetic', 'body' => 'Synthetic']);
    expect($campaign->total_recipients)->toBe(1);
})->with([false, true]);

it('does not make the announcement menu active on an unrelated route for any authorized role shape', function (array $permissions) {
    $this->loginAsAdminWithPermissions($permissions);
    Menu::clearResolvedInstance(NativeMenu::class);
    $this->get(route('admin.dashboard.index'))->assertOk();
    expect(menu()->getCurrentActiveMenu('admin')?->key)->toBe('dashboard');
})->with([
    'dashboard only' => [['dashboard']],
    'child' => [['dashboard', 'marketing.announcements']],
    'parent and child' => [['dashboard', 'marketing', 'marketing.announcements']],
]);

it('keeps listing query cost bounded as the number of unrelated announcements grows', function () {
    $this->loginAsAdminWithPermissions(['marketing.announcements']);
    $counts = [];
    $seeded = 0;
    foreach ([1, 13, 25] as $size) {
        for (; $seeded < $size; $seeded++) {
            $this->announcedProduct();
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->get(route('admin.marketing.announcements.index'))->assertOk();
            $counts[] = collect(DB::getQueryLog())->filter(fn ($row) => Sql::reads($row['query'], 'products|product_attribute_values|announce_[a-z_]+'))->count();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
    expect(max($counts) - min($counts))->toBeLessThanOrEqual(4, 'Listing query cost scales with catalog cardinality: '.json_encode($counts));
});

it('bounds the merchant listing through pagination rather than rendering all announcements', function () {
    $this->loginAsAdminWithPermissions(['marketing.announcements']);
    foreach (range(1, 25) as $n) {
        $this->announcedProduct();
    }
    $page = $this->get(route('admin.marketing.announcements.index'))->assertOk()->viewData('cards');
    expect($page)->toBeInstanceOf(LengthAwarePaginator::class, 'Listing returned an unbounded collection');
    expect($page->count())->toBeLessThan($page->total());
});

it('keeps global product lookup work out of each storefront card render', function () {
    foreach (range(1, 25) as $n) {
        $this->announcedProduct();
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        Blade::render('<x-shop::products.card /> @stack("scripts")');
        $reads = collect(DB::getQueryLog())->filter(fn ($row) => Sql::reads($row['query'], 'products|product_attribute_values'));
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    expect($reads)->toBeEmpty('Rendering a card queried announcement state across catalog products');
});

it('serializes every bounded card status request as a JSON list, not an object', function () {
    $ordinary = $this->createSimpleProduct();
    // Hidden and disabled announcements enter the catalog query, then get filtered.
    // Create them before visible rows so every relevant sparse-key shape is exercised.
    $hidden = $this->announcedProduct();
    $disabled = $this->announcedProduct();
    foreach ([[$hidden, 'visible_individually'], [$disabled, 'status']] as [$product, $code]) {
        $attribute = app(AttributeRepository::class)->findOneByField('code', $code);
        $product->attribute_values()->where('attribute_id', $attribute->id)->update(['boolean_value' => false]);
    }
    $future = $this->announcedProduct();
    $futureTwo = $this->announcedProduct();
    $responses = [
        [[$future->id], [$future->id]],
        [[$ordinary->id, $future->id], [$future->id]],
        [[$hidden->id, $future->id], [$future->id]],
        [[$future->id, $hidden->id], [$future->id]],
        [[$disabled->id, $future->id, $futureTwo->id], [$future->id, $futureTwo->id]],
        [[$ordinary->id, $disabled->id, $hidden->id], []],
    ];
    foreach ($responses as [$ids, $expected]) {
        $response = $this->getJson('/announce/card-status?'.http_build_query(['ids' => $ids]))->assertOk();
        $data = json_decode($response->getContent(), false, flags: JSON_THROW_ON_ERROR);
        expect($data->coming_soon_ids)->toBeArray()->toBe($expected);
    }
});

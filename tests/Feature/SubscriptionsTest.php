<?php

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Norea\Announce\Jobs\SendConfirmation;
use Norea\Announce\Models\Subscriber;
use Norea\Announce\Tests\TestCase;
use Webkul\Core\Models\Locale;

uses(TestCase::class);

it('validates email and refuses an ordinary product', function () {
    Queue::fake();
    $ordinary = $this->createSimpleProduct();
    $announced = $this->announcedProduct();
    $this->postJson(route('shop.announce.notify'), ['product_id' => $ordinary->id, 'email' => 'a@example.test'])->assertUnprocessable();
    $this->postJson(route('shop.announce.notify'), ['product_id' => $announced->id, 'email' => 'broken'])->assertUnprocessable();
    $this->postJson(route('shop.announce.notify'), ['product_id' => $announced->id, 'email' => ['a']])->assertUnprocessable();
    expect(Subscriber::count())->toBe(0);
    Queue::assertNotPushed(SendConfirmation::class);
});

it('deduplicates normalized emails and stores the middleware locale', function () {
    Queue::fake();
    $product = $this->announcedProduct();
    $locale = Locale::firstOrCreate(['code' => 'pl'], ['name' => 'Polish', 'direction' => 'ltr']);
    core()->getCurrentChannel()->locales()->syncWithoutDetaching([$locale->id]);
    core()->getCurrentChannel()->unsetRelation('locales');
    $url = route('shop.announce.notify').'?locale=pl';
    $this->postJson($url, ['product_id' => $product->id, 'email' => ' A@Example.test '])->assertOk();
    $this->postJson($url, ['product_id' => $product->id, 'email' => 'a@example.test'])->assertOk();
    expect(Subscriber::count())->toBe(1)
        ->and(Subscriber::first()->locale)->toBe('pl')
        ->and(Subscriber::first()->confirmed_at)->toBeNull();
    Queue::assertPushed(SendConfirmation::class, 1);
});

it('throttles repeated requests', function () {
    Queue::fake();
    $product = $this->announcedProduct();
    $data = ['product_id' => $product->id, 'email' => 'limited@example.test'];

    for ($i = 0; $i < 3; $i++) {
        $this->postJson(route('shop.announce.notify'), $data)->assertOk();
    }

    $this->postJson(route('shop.announce.notify'), $data)->assertTooManyRequests();
});

it('confirms only signed current tokens and unsubscribes idempotently', function () {
    Queue::fake();
    $product = $this->announcedProduct();
    $this->postJson(route('shop.announce.notify'), ['product_id' => $product->id, 'email' => 'doi@example.test'])->assertOk();
    $subscriber = Subscriber::firstOrFail();
    $job = Queue::pushed(SendConfirmation::class)->first();
    $this->get(route('shop.announce.confirm', $subscriber->id).'?token=wrong')->assertForbidden();
    $this->get($job->confirmUrl)->assertOk();
    expect($subscriber->fresh()->confirmed_at)->not->toBeNull();
    $this->get($job->confirmUrl)->assertForbidden();
    $unsubscribe = URL::signedRoute('shop.announce.unsubscribe', ['subscriber' => $subscriber->id]);
    $this->get($unsubscribe)->assertOk();
    $this->get($unsubscribe)->assertOk();
    expect($subscriber->fresh()->unsubscribed_at)->not->toBeNull();
});

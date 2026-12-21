<?php

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Norea\Announce\Jobs\SendConfirmation;
use Norea\Announce\Models\Subscriber;
use Norea\Announce\Services\AnnouncementSettings;
use Norea\Announce\Tests\TestCase;
use Webkul\Checkout\Facades\Cart;

uses(TestCase::class);

it('registers settings in Bagisto configuration and saves per-channel localized plain text', function () {
    $this->loginAsAdmin();

    $this->get(route('admin.configuration.index', ['general', 'announce']))
        ->assertOk()->assertSee('Product Announcements')->assertSee('Require explicit consent');

    $channel = core()->getCurrentChannelCode();
    $locale = core()->getDefaultLocaleCodeFromDefaultChannel();

    $this->postJson(route('admin.configuration.store', ['general', 'announce']), [
        'channel' => $channel,
        'locale' => $locale,
        'general' => ['announce' => ['settings' => [
            'enabled' => '0',
            'title' => 'Reserve your copy',
            'description' => 'We will write after release.',
            'button' => 'Keep me informed',
            'consent_required' => '1',
            'consent_label' => 'Keep me informed about this title.',
        ]]],
    ])->assertRedirect();

    $this->assertDatabaseHas('core_config', [
        'code' => 'general.announce.settings.title',
        'value' => 'Reserve your copy',
        'channel_code' => $channel,
        'locale_code' => $locale,
    ]);
    $settings = app(AnnouncementSettings::class);

    expect($settings->enabled())->toBeFalse()
        ->and($settings->title())->toBe('Reserve your copy')
        ->and($settings->description())->toBe('We will write after release.')
        ->and($settings->button())->toBe('Keep me informed')
        ->and($settings->consentRequired())->toBeTrue()
        ->and($settings->consentLabel())->toBe('Keep me informed about this title.');
});

it('requires explicit consent on the storefront only when enabled in config', function () {
    Queue::fake();
    $product = $this->announcedProduct();
    $url = route('shop.announce.notify');
    $data = ['product_id' => $product->id, 'email' => 'consent@example.test'];
    $this->setConfig('general.announce.settings.consent_required', '1');

    $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('consent');
    $this->postJson($url, $data + ['consent' => false])->assertUnprocessable()->assertJsonValidationErrors('consent');
    $this->assertDatabaseMissing('announce_subscribers', $data);
    Queue::assertNotPushed(SendConfirmation::class);

    $this->postJson($url, $data + ['consent' => true])->assertOk();
    $this->assertDatabaseHas('announce_subscribers', $data + ['confirmed_at' => null]);
    Queue::assertPushed(SendConfirmation::class, 1);
});

it('disables new storefront subscriptions without unblocking purchase or damaging existing opt-outs', function () {
    Queue::fake();
    $product = $this->announcedProduct();
    $subscriber = Subscriber::create([
        'product_id' => $product->id,
        'email' => 'retained@example.test',
        'confirmed_at' => now(),
    ]);
    $this->setConfig('general.announce.settings.enabled', '0');
    $data = ['product_id' => $product->id, 'email' => 'blocked@example.test'];

    $this->postJson(route('shop.announce.notify'), $data)->assertUnprocessable()->assertJsonValidationErrors('product_id');
    $this->assertDatabaseMissing('announce_subscribers', $data);
    Queue::assertNotPushed(SendConfirmation::class);
    expect(fn () => Cart::addProduct($product, ['product_id' => $product->id, 'quantity' => 1]))
        ->toThrow(ValidationException::class);

    $this->get(URL::signedRoute('shop.announce.unsubscribe', ['subscriber' => $subscriber->id]))->assertOk();
    expect($subscriber->fresh()->unsubscribed_at)->not->toBeNull();
});

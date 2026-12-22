<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Norea\Announce\Models\Delivery;
use Norea\Announce\Models\Subscriber;
use Norea\Announce\Services\CampaignService;
use Norea\Announce\Tests\TestCase;
use Webkul\Checkout\Cart as NativeCart;
use Webkul\Core\Menu as NativeMenu;

uses(TestCase::class);

// This tests a stable semantic contract, not the method used to dispatch an event.
it('retains accepted delivery across a downstream integration failure and replay', function () {
    Queue::fake();
    $product = $this->announcedProduct();
    $recipient = Subscriber::create([
        'product_id' => $product->id, 'email' => 'downstream@example.test', 'locale' => 'en', 'confirmed_at' => now(),
    ]);
    $attempts = 0;
    Event::listen('announce.campaign.send.after', function () use (&$attempts) {
        if (++$attempts === 1) {
            throw new RuntimeException('Synthetic downstream fault');
        }
    });
    $service = app(CampaignService::class);
    $campaign = $service->start(['product_id' => $product->id, 'subject' => 'Synthetic', 'body' => 'Synthetic']);
    try {
        $service->run($campaign->id);
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Synthetic downstream fault');
    }
    // Prove the externally completed effect; do not assume an implementation transaction boundary.
    expect($attempts)->toBeGreaterThan(0);
    $accepted = $recipient->fresh()->notified_at !== null;
    $sentStatus = Delivery::where('campaign_id', $campaign->id)->where('subscriber_id', $recipient->id)->sole()->status;
    $service->run($campaign->id);
    $service->run($campaign->id);
    expect($accepted)->toBeTrue('Accepted transport was not durably recorded')
        ->and($sentStatus)->toBe('sent')
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1)
        ->and($campaign->fresh()->sent_count)->toBe(1);
});

it('does not globally substitute native Cart or Menu implementations', function () {
    expect(get_class(app(NativeCart::class)))->toBe(NativeCart::class)
        ->and(get_class(app(NativeMenu::class)))->toBe(NativeMenu::class);
});

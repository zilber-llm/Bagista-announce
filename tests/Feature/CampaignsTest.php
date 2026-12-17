<?php

use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Norea\Announce\Jobs\SendAnnouncementCampaign;
use Norea\Announce\Mail\ProductReleasedMail;
use Norea\Announce\Models\Campaign;
use Norea\Announce\Models\Delivery;
use Norea\Announce\Models\Subscriber;
use Norea\Announce\Services\CampaignService;
use Norea\Announce\Tests\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Webkul\Product\Repositories\ProductRepository;

beforeEach(function () {
    Queue::fake();
    $this->product = $this->announcedProduct();
    $this->subscriber = Subscriber::create([
        'product_id' => $this->product->id, 'email' => 'release@example.test', 'locale' => 'pl', 'confirmed_at' => now(),
    ]);
    $this->data = ['product_id' => $this->product->id, 'subject' => 'Release', 'body' => 'Synthetic test'];
});

uses(TestCase::class);

it('queues once, excludes unconfirmed and unsubscribed, and prevents another active campaign', function () {
    Subscriber::create(['product_id' => $this->product->id, 'email' => 'pending@example.test']);
    Subscriber::create(['product_id' => $this->product->id, 'email' => 'unsub@example.test', 'confirmed_at' => now(), 'unsubscribed_at' => now()]);
    $campaign = app(CampaignService::class)->start($this->data);
    expect($campaign->total_recipients)->toBe(1)->and($this->subscriber->fresh()->notified_at)->toBeNull();
    Queue::assertPushed(SendAnnouncementCampaign::class, 1);
    expect(fn () => app(CampaignService::class)->start($this->data))->toThrow(ValidationException::class);
});

it('marks sent only after transport success and skips repeated execution', function () {
    app()->setLocale('uk');
    $service = app(CampaignService::class);
    $campaign = $service->start($this->data);
    $service->run($campaign->id);
    $service->run($campaign->id);
    expect($this->subscriber->fresh()->notified_at)->not->toBeNull()
        ->and($campaign->fresh()->sent_count)->toBe(1)
        ->and($campaign->fresh()->status)->toBe('done')
        ->and($campaign->fresh()->active_product_id)->toBeNull()
        ->and(app()->getLocale())->toBe('uk')
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
    $message = Mail::mailer('array')->getSymfonyTransport()->messages()->first();
    expect($message->getOriginalMessage()->getHtmlBody())->toContain('Wypisz się');
    expect(fn () => $service->start($this->data))->toThrow(ValidationException::class);
});

it('does not mark sent when Mail fake supplies no transport acknowledgement', function () {
    Mail::fake();
    $campaign = app(CampaignService::class)->start($this->data);
    expect(fn () => app(CampaignService::class)->run($campaign->id))->toThrow(RuntimeException::class);
    Mail::assertSent(ProductReleasedMail::class, 1);
    expect($this->subscriber->fresh()->notified_at)->toBeNull()->and($campaign->fresh()->sent_count)->toBe(0);
});

it('restores locale after a mail transport exception and retries without false Sent', function () {
    app()->setLocale('uk');
    $transport = Mockery::mock(TransportInterface::class);
    $transport->shouldReceive('send')->once()->andThrow(new RuntimeException('Synthetic transport failure'));
    Mail::mailer()->setSymfonyTransport($transport);
    $service = app(CampaignService::class);
    $campaign = $service->start($this->data);
    expect(fn () => $service->run($campaign->id))->toThrow(RuntimeException::class);
    expect(app()->getLocale())->toBe('uk')->and($this->subscriber->fresh()->notified_at)->toBeNull();
    Mail::purge();
    $service->run($campaign->id);
    expect($campaign->fresh()->sent_count)->toBe(1);
});

it('rechecks unsubscribe after the recipient snapshot', function () {
    $service = app(CampaignService::class);
    $campaign = $service->start($this->data);
    $this->subscriber->update(['unsubscribed_at' => now()]);
    $service->run($campaign->id);
    expect($campaign->fresh()->sent_count)->toBe(0)->and($campaign->fresh()->status)->toBe('done');
});

it('scopes manual sent changes and refuses edits during a campaign', function () {
    $service = app(CampaignService::class);
    $other = Subscriber::create(['product_id' => $this->createSimpleProduct()->id, 'email' => 'other@example.test']);
    $data = ['product_id' => $this->product->id, 'ids' => [$this->subscriber->id, $other->id], 'sent' => [$this->subscriber->id, $other->id]];
    $service->setSent($data);
    expect($this->subscriber->fresh()->notified_at)->not->toBeNull()->and($other->fresh()->notified_at)->toBeNull();
    $data['sent'] = [];
    $service->setSent($data);
    expect($this->subscriber->fresh()->notified_at)->toBeNull();
    $service->start($this->data);
    expect(fn () => $service->setSent($data))->toThrow(ValidationException::class);
});

it('retains a successful recipient when the next transport call fails and retries only the remainder', function () {
    $second = Subscriber::create([
        'product_id' => $this->product->id, 'email' => 'second@example.test', 'locale' => 'en', 'confirmed_at' => now(),
    ]);
    $transport = new class extends ArrayTransport
    {
        public int $calls = 0;

        public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
        {
            if (++$this->calls === 2) {
                throw new RuntimeException('Second recipient failed');
            }

            return parent::send($message, $envelope);
        }
    };
    Mail::mailer()->setSymfonyTransport($transport);
    $service = app(CampaignService::class);
    $campaign = $service->start($this->data);
    expect(fn () => $service->run($campaign->id))->toThrow(RuntimeException::class);
    expect($this->subscriber->fresh()->notified_at)->not->toBeNull()
        ->and($second->fresh()->notified_at)->toBeNull()->and($campaign->fresh()->sent_count)->toBe(1);
    $service->run($campaign->id);
    expect($campaign->fresh()->sent_count)->toBe(2)->and($transport->messages())->toHaveCount(2);
});

it('releases the active product on terminal failure so remaining recipients can be relaunched', function () {
    $service = app(CampaignService::class);
    $campaign = $service->start($this->data);
    (new SendAnnouncementCampaign($campaign->id))->failed(new RuntimeException('Terminal synthetic failure'));
    expect($campaign->fresh()->status)->toBe('failed')->and($campaign->fresh()->active_product_id)->toBeNull()
        ->and($this->subscriber->fresh()->notified_at)->toBeNull();
    $replacement = $service->start($this->data);
    $service->run($campaign->id);
    expect($replacement->id)->not->toBe($campaign->id)->and($campaign->fresh()->status)->toBe('failed');
});

it('cascades subscribers, campaigns and deliveries when a product is removed', function () {
    $campaign = app(CampaignService::class)->start($this->data);
    app(ProductRepository::class)->delete($this->product->id);
    expect(Subscriber::find($this->subscriber->id))->toBeNull()
        ->and(Campaign::find($campaign->id))->toBeNull()
        ->and(Delivery::where('campaign_id', $campaign->id)->count())->toBe(0);
});

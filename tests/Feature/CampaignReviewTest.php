<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Norea\Announce\Jobs\SendAnnouncementCampaign;
use Norea\Announce\Models\Campaign;
use Norea\Announce\Models\Delivery;
use Norea\Announce\Models\Subscriber;
use Norea\Announce\Services\CampaignService;
use Norea\Announce\Tests\Support\Sql;
use Norea\Announce\Tests\TestCase;
use Symfony\Component\Mailer\Transport\TransportInterface;

uses(TestCase::class);

beforeEach(function () {
    Queue::fake();
    $this->product = $this->announcedProduct();
    $this->service = app(CampaignService::class);
    $this->data = ['product_id' => $this->product->id, 'subject' => 'Review', 'body' => 'Synthetic review mail'];
    $this->subscribers = function (int $count) {
        $now = now();

        Subscriber::insert(array_map(fn ($number) => [
            'product_id' => $this->product->id,
            'email' => "review-{$number}@example.test",
            'locale' => 'en',
            'confirmed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], range(1, $count)));
    };
});

it('commits transport acceptance before a failing integration listener and never re-sends it', function () {
    ($this->subscribers)(1);
    $events = [];
    $before = (new Delivery)->getConnection()->transactionLevel();
    Event::listen('announce.campaign.send.after', function ($campaign, $subscriber) use (&$events) {
        $events[] = [
            Delivery::where('campaign_id', $campaign->id)->where('subscriber_id', $subscriber->id)->sole()->status,
            $subscriber->fresh()->notified_at !== null,
            $campaign->getConnection()->transactionLevel(),
        ];

        throw new RuntimeException('Synthetic post-send listener failure');
    });

    $campaign = $this->service->start($this->data);
    $job = Queue::pushed(SendAnnouncementCampaign::class)->sole();
    $job->handle($this->service);
    $job->handle($this->service);

    expect($events)->toBe([['sent', true, $before]])
        ->and($campaign->fresh()->sent_count)->toBe(1)
        ->and($campaign->fresh()->status)->toBe('done')
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('releases the campaign after a partial queue submission failure and ignores the stale submitted job', function () {
    ($this->subscribers)(CampaignService::BATCH_SIZE + 1);
    $submitted = [];
    $realBus = Bus::getFacadeRoot();
    Bus::partialMock()->shouldReceive('dispatch')->twice()
        ->with(Mockery::type(SendAnnouncementCampaign::class))
        ->andReturnUsing(function (SendAnnouncementCampaign $job) use (&$submitted) {
            if ($submitted !== []) {
                throw new RuntimeException('Synthetic queue submission failure');
            }

            $submitted[] = $job;
        });

    expect(fn () => $this->service->start($this->data))->toThrow(ValidationException::class);

    $campaign = Campaign::where('product_id', $this->product->id)->sole();
    expect($campaign->status)->toBe('failed')
        ->and($campaign->active_product_id)->toBeNull()
        ->and($campaign->error)->toBe('Synthetic queue submission failure');
    $this->service->assertIdle($this->product->id);
    $submitted[0]->handle($this->service);

    expect($campaign->fresh()->sent_count)->toBe(0)
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(0);

    Bus::swap($realBus);
    $replacement = $this->service->start($this->data);
    expect($replacement->id)->not->toBe($campaign->id)
        ->and($replacement->total_recipients)->toBe($campaign->total_recipients);
    Queue::assertPushed(SendAnnouncementCampaign::class, 2);
});

it('bulk snapshots recipients and queues bounded batches whose terminal failures are isolated', function () {
    ($this->subscribers)(CampaignService::BATCH_SIZE + 1);
    $connection = (new Delivery)->getConnection();
    $connection->flushQueryLog();
    $connection->enableQueryLog();

    try {
        $campaign = $this->service->start($this->data);
        $inserts = collect($connection->getQueryLog())->filter(
            fn ($entry) => Sql::inserts($entry['query'], 'announce_deliveries'),
        );
    } finally {
        $connection->disableQueryLog();
        $connection->flushQueryLog();
    }

    $jobs = Queue::pushed(SendAnnouncementCampaign::class)->values();
    expect($inserts)->toHaveCount(1)
        ->and($campaign->total_recipients)->toBe(CampaignService::BATCH_SIZE + 1)
        ->and($jobs)->toHaveCount(2)
        ->and($jobs[0]->lastDeliveryId)->toBeLessThan($jobs[1]->firstDeliveryId);

    $jobs[0]->failed(new RuntimeException('Synthetic batch terminal failure'));
    expect($campaign->fresh()->active_product_id)->toBe($this->product->id);
    expect(fn () => $this->service->start($this->data))->toThrow(ValidationException::class);

    $jobs[1]->handle($this->service);
    $jobs[1]->handle($this->service);

    expect(Delivery::where('campaign_id', $campaign->id)->where('status', 'failed')->count())
        ->toBe(CampaignService::BATCH_SIZE)
        ->and($campaign->fresh()->status)->toBe('failed')
        ->and($campaign->fresh()->active_product_id)->toBeNull()
        ->and($campaign->fresh()->sent_count)->toBe(1)
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('retries one transiently failed batch without resending the independently completed batch', function () {
    ($this->subscribers)(CampaignService::BATCH_SIZE + 1);
    $campaign = $this->service->start($this->data);
    $jobs = Queue::pushed(SendAnnouncementCampaign::class)->values();
    expect($jobs)->toHaveCount(2);

    $jobs[1]->handle($this->service);
    $transport = Mockery::mock(TransportInterface::class);
    $transport->shouldReceive('send')->once()->andThrow(new RuntimeException('Transient batch failure'));
    Mail::mailer()->setSymfonyTransport($transport);
    expect(fn () => $jobs[0]->handle($this->service))->toThrow(RuntimeException::class, 'Transient batch failure');

    expect(Delivery::where('campaign_id', $campaign->id)->where('status', 'sent')->pluck('id')->all())
        ->toBe([$jobs[1]->firstDeliveryId])
        ->and($campaign->fresh()->active_product_id)->toBe($this->product->id);

    Mail::purge();
    $jobs[0]->handle($this->service);
    $jobs[1]->handle($this->service);

    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(CampaignService::BATCH_SIZE)
        ->and($campaign->fresh()->sent_count)->toBe(CampaignService::BATCH_SIZE + 1)
        ->and($campaign->fresh()->status)->toBe('done')
        ->and($campaign->fresh()->active_product_id)->toBeNull();
});

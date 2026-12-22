<?php

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Norea\Announce\Jobs\SendAnnouncementCampaign;
use Norea\Announce\Models\Delivery;
use Norea\Announce\Models\Subscriber;
use Norea\Announce\Services\CampaignService;
use Norea\Announce\Tests\TestCase;

uses(TestCase::class);

dataset('campaign batch edges', function () {
    $size = defined(CampaignService::class.'::BATCH_SIZE') ? CampaignService::BATCH_SIZE : 25;
    foreach (array_unique([1, $size - 1, $size, $size + 1, 2 * $size + 1]) as $count) {
        yield (string) $count => [$count];
    }
});

it('partitions every eligible recipient exactly once independently of batch size and order', function (int $count) {
    Queue::fake();
    $product = $this->announcedProduct();
    $now = now();
    Subscriber::insert(array_map(fn ($n) => [
        'product_id' => $product->id, 'email' => "batch-$n@example.test", 'locale' => 'en',
        'confirmed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
    ], range(1, $count)));
    Subscriber::create(['product_id' => $product->id, 'email' => 'not-confirmed@example.test', 'locale' => 'en']);
    $service = app(CampaignService::class);
    $campaign = $service->start(['product_id' => $product->id, 'subject' => 'Synthetic', 'body' => 'Synthetic']);
    $bound = defined(CampaignService::class.'::BATCH_SIZE') ? CampaignService::BATCH_SIZE : 25;
    $jobs = Queue::pushed(SendAnnouncementCampaign::class)->values();
    expect($campaign->total_recipients)->toBe($count)
        ->and($jobs)->toHaveCount((int) ceil($count / $bound));
    $all = Delivery::where('campaign_id', $campaign->id)->pluck('id')->sort()->values()->all();
    $union = [];
    foreach ($jobs as $job) {
        // A legacy unbounded job covers the entire campaign; newer jobs expose explicit ranges.
        $ids = isset($job->firstDeliveryId, $job->lastDeliveryId)
            ? Delivery::where('campaign_id', $campaign->id)->whereBetween('id', [$job->firstDeliveryId, $job->lastDeliveryId])->pluck('id')->all()
            : $all;
        expect(count($ids))->toBeGreaterThan(0)->toBeLessThanOrEqual($bound);
        $union = array_merge($union, $ids);
    }
    sort($union);
    expect($union)->toBe($all)->toHaveCount($count);
    foreach ($jobs->reverse() as $job) {
        $job->handle($service);
        $job->handle($service);
    }
    expect($campaign->fresh()->sent_count)->toBe($count)
        ->and($campaign->fresh()->status)->toBe('done')
        ->and($campaign->fresh()->active_product_id)->toBeNull()
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount($count);
})->with('campaign batch edges');

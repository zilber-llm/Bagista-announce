<?php

namespace Norea\Announce\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Norea\Announce\Services\CampaignService;

class SendAnnouncementCampaign implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $timeout = 120;

    /** Delay each transient retry in seconds. */
    public $backoff = [30, 120];

    /** Null boundaries preserve compatibility with jobs queued by v1.1.0. */
    public function __construct(
        public int $campaignId,
        public ?int $firstDeliveryId = null,
        public ?int $lastDeliveryId = null,
    ) {}

    public function handle(CampaignService $campaigns): void
    {
        $campaigns->run($this->campaignId, $this->firstDeliveryId ?? null, $this->lastDeliveryId ?? null);
    }

    public function failed(?\Throwable $exception): void
    {
        app(CampaignService::class)->fail(
            $this->campaignId,
            $exception ?? new \RuntimeException('Worker failed.'),
            $this->firstDeliveryId ?? null,
            $this->lastDeliveryId ?? null,
        );
    }
}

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

    public $backoff = [30, 120];

    public function __construct(public int $campaignId) {}

    public function handle(CampaignService $campaigns): void
    {
        $campaigns->run($this->campaignId);
    }

    public function failed(?\Throwable $exception): void
    {
        app(CampaignService::class)->fail($this->campaignId, $exception ?? new \RuntimeException('Worker failed.'));
    }
}

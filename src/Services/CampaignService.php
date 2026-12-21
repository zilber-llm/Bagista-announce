<?php

namespace Norea\Announce\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Norea\Announce\Jobs\SendAnnouncementCampaign;
use Norea\Announce\Mail\ProductReleasedMail;
use Norea\Announce\Repositories\CampaignRepository;
use Norea\Announce\Repositories\DeliveryRepository;
use Norea\Announce\Repositories\SubscriberRepository;
use Throwable;
use Webkul\Product\Repositories\ProductRepository;

class CampaignService
{
    /** Maximum recipient deliveries assigned to one worker job. */
    public const BATCH_SIZE = 25;

    public function __construct(
        protected CampaignRepository $campaigns,
        protected SubscriberRepository $subscribers,
        protected DeliveryRepository $deliveries,
        protected ProductRepository $products,
        protected ComingSoon $comingSoon,
        protected AnnouncementMailer $mailer,
    ) {}

    /** Serialize campaign creation on the product row and enforce it with a unique key. */
    public function start(array $data): object
    {
        $connection = $this->campaigns->getModel()->getConnection();

        return $connection->transaction(function () use ($data, $connection) {
            $productId = $data['product_id'];
            $this->campaigns->lockProduct($this->products, $productId);
            $this->assertIdle($productId);

            if (! $this->comingSoon->enabled($productId)) {
                throw ValidationException::withMessages(['product_id' => trans('announce::app.shop.unavailable')]);
            }

            $eligible = $this->eligible($productId);

            if (! $eligible->exists()) {
                throw ValidationException::withMessages(['product_id' => trans('announce::app.admin.flash.no-recipients')]);
            }

            Event::dispatch('announce.campaign.before', [$data]);
            $campaign = $this->campaigns->create($data + [
                'active_product_id' => $productId, 'locale' => app()->getLocale(),
                'status' => 'queued', 'total_recipients' => 0,
            ]);
            $total = $this->deliveries->snapshot($campaign->id, $eligible);

            if ($total === 0) {
                throw ValidationException::withMessages(['product_id' => trans('announce::app.admin.flash.no-recipients')]);
            }

            $campaign->update(['total_recipients' => $total]);
            $connection->afterCommit(fn () => $this->enqueue($campaign->id));

            return $campaign;
        });
    }

    public function assertIdle(int $productId): void
    {
        if ($this->campaigns->hasActiveForProduct($productId)) {
            throw ValidationException::withMessages(['product_id' => trans('announce::app.admin.active-campaign')]);
        }
    }

    public function eligible(int $productId): Builder
    {
        return $this->subscribers->eligibleForProduct($productId);
    }

    /** Queue only committed work, and release the product if any submission fails. */
    private function enqueue(int $campaignId): void
    {
        try {
            $this->deliveries->forCampaign($campaignId)->select('id')->chunkById(
                self::BATCH_SIZE,
                fn ($batch) => $this->dispatchBatch($campaignId, $batch->first()->id, $batch->last()->id),
            );
        } catch (Throwable $exception) {
            $this->fail($campaignId, $exception);
            report($exception);

            throw ValidationException::withMessages(['product_id' => trans('announce::app.admin.status.failed')]);
        }
    }

    private function dispatchBatch(int $campaignId, int $first, int $last): void
    {
        Bus::dispatch(new SendAnnouncementCampaign($campaignId, $first, $last));
    }

    /** Each recipient commits separately; retries skip transport-confirmed recipients. */
    public function run(int $campaignId, ?int $first = null, ?int $last = null): void
    {
        $this->deliveries->forCampaign($campaignId, $first, $last)->where('status', 'pending')->select('id')
            ->chunkById(self::BATCH_SIZE, function ($batch) use ($campaignId) {
                foreach ($batch as $row) {
                    $this->sendDelivery($campaignId, $row->id);
                }
            });

        $this->finalizeIfFinished($campaignId);
    }

    private function sendDelivery(int $campaignId, int $deliveryId): void
    {
        $accepted = $this->campaigns->getModel()->getConnection()->transaction(function () use ($campaignId, $deliveryId) {
            $campaign = $this->campaigns->findForUpdate($campaignId);

            if (! $campaign || ! $campaign->active_product_id) {
                return null;
            }

            $delivery = $this->deliveries->forCampaign($campaignId)->find($deliveryId);

            if (! $delivery || $delivery->status !== 'pending') {
                return null;
            }

            if ($campaign->status !== 'sending') {
                $campaign->update(['status' => 'sending']);
            }

            $subscriber = $this->subscribers->forProduct($campaign->product_id)
                ->lockForUpdate()->find($delivery->subscriber_id);

            if (! $subscriber || ! $subscriber->confirmed_at || $subscriber->unsubscribed_at || $subscriber->notified_at) {
                $delivery->update(['status' => 'skipped']);

                return null;
            }

            Event::dispatch('announce.campaign.send.before', [$campaign, $subscriber]);
            $this->mailer->send($subscriber->email, $subscriber->locale ?: 'en', new ProductReleasedMail(
                $this->products->findOrFail($campaign->product_id), $campaign->subject, $campaign->body,
                URL::signedRoute('shop.announce.unsubscribe', ['subscriber' => $subscriber->id]),
            ));
            $subscriber->update(['notified_at' => now()]);
            $delivery->update(['status' => 'sent', 'sent_at' => now()]);
            $campaign->increment('sent_count');

            return [$campaign, $subscriber];
        });

        if ($accepted !== null) {
            $this->dispatchAfterCommit('announce.campaign.send.after', $accepted);
        }
    }

    private function finalizeIfFinished(int $campaignId): void
    {
        $completed = $this->campaigns->getModel()->getConnection()->transaction(function () use ($campaignId) {
            $campaign = $this->campaigns->findForUpdate($campaignId);

            if (! $campaign || ! $campaign->active_product_id) {
                return null;
            }

            if ($this->deliveries->forCampaign($campaignId)->where('status', 'pending')->exists()) {
                return null;
            }

            $failed = $this->deliveries->forCampaign($campaignId)->where('status', 'failed')->exists();
            $campaign->update(['status' => $failed ? 'failed' : 'done', 'active_product_id' => null]);

            return $failed ? null : $campaign;
        });

        if ($completed !== null) {
            $this->dispatchAfterCommit('announce.campaign.after', [$completed]);
        }
    }

    /** Observer failure cannot undo an accepted delivery or successful finalization. */
    private function dispatchAfterCommit(string $event, array $arguments): void
    {
        $this->campaigns->getModel()->getConnection()->afterCommit(static function () use ($event, $arguments) {
            try {
                Event::dispatch($event, $arguments);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    /** A terminal failure affects only its batch, or the whole campaign if queue submission failed. */
    public function fail(int $campaignId, Throwable $exception, ?int $first = null, ?int $last = null): void
    {
        $this->campaigns->getModel()->getConnection()->transaction(function () use ($campaignId, $exception, $first, $last) {
            $campaign = $this->campaigns->findForUpdate($campaignId);

            if (! $campaign || ! $campaign->active_product_id) {
                return;
            }

            $message = mb_substr($exception->getMessage(), 0, 1000);

            if ($first !== null && $last !== null) {
                $this->deliveries->failPending($campaignId, $first, $last);
                $campaign->update(['error' => $message]);

                return;
            }

            $campaign->update(['status' => 'failed', 'error' => $message, 'active_product_id' => null]);
        });

        if ($first !== null && $last !== null) {
            $this->finalizeIfFinished($campaignId);
        }
    }

    public function setSent(array $data): void
    {
        $this->campaigns->getModel()->getConnection()->transaction(function () use ($data) {
            $this->campaigns->lockProduct($this->products, $data['product_id']);
            $this->assertIdle($data['product_id']);
            $rows = $this->subscribers->forProduct($data['product_id'])
                ->whereIn('id', $data['ids'])->lockForUpdate()->get();
            $sentIds = array_map('intval', $data['sent'] ?? []);

            foreach ($rows as $row) {
                $sent = in_array($row->id, $sentIds, true);

                if ($sent !== (bool) $row->notified_at) {
                    $row->update(['notified_at' => $sent ? now() : null]);
                }
            }
        });
    }
}

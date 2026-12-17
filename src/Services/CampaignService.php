<?php

namespace Norea\Announce\Services;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Norea\Announce\Jobs\SendAnnouncementCampaign;
use Norea\Announce\Mail\ProductReleasedMail;
use Norea\Announce\Repositories\CampaignRepository;
use Norea\Announce\Repositories\DeliveryRepository;
use Norea\Announce\Repositories\SubscriberRepository;
use Webkul\Product\Repositories\ProductRepository;

class CampaignService
{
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
        return $this->campaigns->getModel()->getConnection()->transaction(function () use ($data) {
            $this->products->getModel()->newQuery()->lockForUpdate()->findOrFail($data['product_id']);
            $this->assertIdle($data['product_id']);

            if (! $this->comingSoon->enabled($data['product_id'])) {
                throw ValidationException::withMessages(['product_id' => trans('announce::app.shop.unavailable')]);
            }

            $ids = $this->eligible($data['product_id'])->pluck('id');

            if ($ids->isEmpty()) {
                throw ValidationException::withMessages(['product_id' => trans('announce::app.admin.flash.no-recipients')]);
            }

            Event::dispatch('announce.campaign.before', [$data]);
            $campaign = $this->campaigns->create($data + [
                'active_product_id' => $data['product_id'], 'locale' => app()->getLocale(),
                'status' => 'queued', 'total_recipients' => $ids->count(),
            ]);

            foreach ($ids as $id) {
                $this->deliveries->create(['campaign_id' => $campaign->id, 'subscriber_id' => $id, 'status' => 'pending']);
            }

            SendAnnouncementCampaign::dispatch($campaign->id)->afterCommit();

            return $campaign;
        });
    }

    public function assertIdle(int $productId): void
    {
        if ($this->campaigns->getModel()->newQuery()->where('active_product_id', $productId)->exists()) {
            throw ValidationException::withMessages(['product_id' => trans('announce::app.admin.active-campaign')]);
        }
    }

    public function eligible(int $productId)
    {
        return $this->subscribers->getModel()->newQuery()->where('product_id', $productId)
            ->whereNotNull('confirmed_at')->whereNull('unsubscribed_at')->whereNull('notified_at');
    }

    /** Each recipient commits separately; retries skip transport-confirmed recipients. */
    public function run(int $campaignId): void
    {
        $ids = $this->deliveries->getModel()->newQuery()->where('campaign_id', $campaignId)->orderBy('id')->pluck('id');

        foreach ($ids as $id) {
            $this->campaigns->getModel()->getConnection()->transaction(function () use ($campaignId, $id) {
                $campaign = $this->campaigns->getModel()->newQuery()->lockForUpdate()->find($campaignId);

                if (! $campaign || ! $campaign->active_product_id) {
                    return;
                }

                $delivery = $this->deliveries->find($id);

                if (! $delivery || $delivery->status !== 'pending') {
                    return;
                }

                $campaign->update(['status' => 'sending', 'error' => null]);
                $subscriber = $this->subscribers->getModel()->newQuery()->lockForUpdate()->find($delivery->subscriber_id);

                if (! $subscriber || ! $subscriber->confirmed_at || $subscriber->unsubscribed_at || $subscriber->notified_at) {
                    $delivery->update(['status' => 'skipped']);

                    return;
                }

                Event::dispatch('announce.campaign.send.before', [$campaign, $subscriber]);
                $this->mailer->send($subscriber->email, $subscriber->locale ?: 'en', new ProductReleasedMail(
                    $this->products->findOrFail($campaign->product_id), $campaign->subject, $campaign->body,
                    URL::signedRoute('shop.announce.unsubscribe', ['subscriber' => $subscriber->id]),
                ));
                $subscriber->update(['notified_at' => now()]);
                $delivery->update(['status' => 'sent', 'sent_at' => now()]);
                $campaign->increment('sent_count');
                Event::dispatch('announce.campaign.send.after', [$campaign, $subscriber]);
            });
        }

        $this->campaigns->getModel()->getConnection()->transaction(function () use ($campaignId) {
            $campaign = $this->campaigns->getModel()->newQuery()->lockForUpdate()->find($campaignId);

            if (! $campaign || ! $campaign->active_product_id) {
                return;
            }

            $campaign->update(['status' => 'done', 'active_product_id' => null, 'error' => null]);
            Event::dispatch('announce.campaign.after', [$campaign]);
        });
    }

    /** A terminal failure releases the product; pending recipients remain eligible. */
    public function fail(int $campaignId, \Throwable $exception): void
    {
        $this->campaigns->getModel()->newQuery()->whereKey($campaignId)->whereNotNull('active_product_id')->update([
            'status' => 'failed', 'error' => mb_substr($exception->getMessage(), 0, 1000), 'active_product_id' => null,
        ]);
    }

    public function setSent(array $data): void
    {
        $this->campaigns->getModel()->getConnection()->transaction(function () use ($data) {
            $this->products->getModel()->newQuery()->lockForUpdate()->findOrFail($data['product_id']);
            $this->assertIdle($data['product_id']);
            $rows = $this->subscribers->getModel()->newQuery()->where('product_id', $data['product_id'])
                ->whereIn('id', $data['ids'])->lockForUpdate()->get();

            foreach ($rows as $row) {
                $sent = in_array($row->id, array_map('intval', $data['sent'] ?? []), true);

                if ($sent !== (bool) $row->notified_at) {
                    $row->update(['notified_at' => $sent ? now() : null]);
                }
            }
        });
    }
}

<?php

namespace Norea\Announce\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Norea\Announce\Contracts\Delivery;
use Webkul\Core\Eloquent\Repository;

class DeliveryRepository extends Repository
{
    public function model(): string
    {
        return Delivery::class;
    }

    /** Record the recipient snapshot in one INSERT … SELECT, without hydrating each row. */
    public function snapshot(int $campaignId, Builder $recipients): int
    {
        $now = now();
        $ids = $recipients->getModel()->qualifyColumn('id');

        return $this->getModel()->newQuery()->toBase()->insertUsing(
            ['campaign_id', 'subscriber_id', 'status', 'created_at', 'updated_at'],
            (clone $recipients)->selectRaw("?, {$ids}, ?, ?, ?", [$campaignId, 'pending', $now, $now])->toBase(),
        );
    }

    public function forCampaign(int $campaignId, ?int $first = null, ?int $last = null): Builder
    {
        return $this->getModel()->newQuery()->where('campaign_id', $campaignId)
            ->when($first !== null, fn (Builder $query) => $query->where('id', '>=', $first))
            ->when($last !== null, fn (Builder $query) => $query->where('id', '<=', $last));
    }

    public function failPending(int $campaignId, int $first, int $last): void
    {
        $this->forCampaign($campaignId, $first, $last)->where('status', 'pending')->update(['status' => 'failed']);
    }
}

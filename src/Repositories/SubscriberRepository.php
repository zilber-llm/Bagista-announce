<?php

namespace Norea\Announce\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Norea\Announce\Contracts\Subscriber;
use Webkul\Core\Eloquent\Repository;

class SubscriberRepository extends Repository
{
    public function model(): string
    {
        return Subscriber::class;
    }

    /** Scope subscription access to the named product, never its variants. */
    public function forProduct(int $productId): Builder
    {
        return $this->getModel()->newQuery()->where('product_id', $productId);
    }

    /** Query the unsent, opted-in recipients for an individual product. */
    public function eligibleForProduct(int $productId): Builder
    {
        return $this->eligible($this->forProduct($productId));
    }

    /** Count exactly the recipients eligible for each displayed product. */
    public function eligibleCounts(array $productIds): array
    {
        return $this->eligible($this->getModel()->newQuery()->whereIn('product_id', $productIds))
            ->selectRaw('product_id, COUNT(*) as recipient_count')
            ->groupBy('product_id')
            ->pluck('recipient_count', 'product_id')
            ->all();
    }

    /** Find or create a subscription without copying data from another product. */
    public function findOrCreateForProduct(int $productId, string $email, string $locale): object
    {
        return $this->forProduct($productId)->firstOrCreate([
            'product_id' => $productId, 'email' => $email,
        ], ['locale' => $locale]);
    }

    /** Lock a subscription for a confirmation-state transition. */
    public function lockById(int $id): object
    {
        return $this->getModel()->newQuery()->lockForUpdate()->findOrFail($id);
    }

    /** Run only state changes that can be committed together. */
    public function transaction(callable $callback): mixed
    {
        return $this->getModel()->getConnection()->transaction($callback);
    }

    /** Keep campaign selection and aggregate counts on the same rules. */
    protected function eligible(Builder $query): Builder
    {
        return $query->whereNotNull('confirmed_at')->whereNull('unsubscribed_at')->whereNull('notified_at');
    }
}

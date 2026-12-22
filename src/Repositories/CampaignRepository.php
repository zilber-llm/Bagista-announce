<?php

namespace Norea\Announce\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Norea\Announce\Contracts\Campaign;
use Webkul\Core\Eloquent\Repository;
use Webkul\Product\Repositories\ProductRepository;

class CampaignRepository extends Repository
{
    /** Fetch the most recent campaign for each displayed product in a single query. */
    public function latestForProducts(array $productIds): Collection
    {
        $latest = $this->getModel()->newQuery()->whereIn('product_id', $productIds)
            ->selectRaw('MAX(id)')->groupBy('product_id');

        return $this->getModel()->newQuery()->whereIn('id', $latest)->get()->keyBy('product_id');
    }

    public function model(): string
    {
        return Campaign::class;
    }

    /** Run campaign mutations on the repository's database connection. */
    public function transaction(callable $callback): mixed
    {
        return $this->getModel()->getConnection()->transaction($callback);
    }

    /** Schedule integration effects only after the enclosing transaction commits. */
    public function afterCommit(callable $callback): void
    {
        $this->getModel()->getConnection()->afterCommit($callback);
    }

    /** Serialize campaign state mutations with product-level updates. */
    public function lockProduct(ProductRepository $products, int $productId): void
    {
        $products->getModel()->newQuery()->lockForUpdate()->findOrFail($productId);
    }

    /** Serialize delivery and finalization decisions for the same campaign. */
    public function findForUpdate(int $campaignId): ?Model
    {
        return $this->getModel()->newQuery()->lockForUpdate()->find($campaignId);
    }

    public function hasActiveForProduct(int $productId): bool
    {
        return $this->getModel()->newQuery()->where('active_product_id', $productId)->exists();
    }
}

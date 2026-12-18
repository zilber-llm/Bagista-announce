<?php

namespace Norea\Announce\Repositories;

use Illuminate\Database\Eloquent\Model;
use Norea\Announce\Contracts\Campaign;
use Webkul\Core\Eloquent\Repository;
use Webkul\Product\Repositories\ProductRepository;

class CampaignRepository extends Repository
{
    public function model(): string
    {
        return Campaign::class;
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

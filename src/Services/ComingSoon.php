<?php

namespace Norea\Announce\Services;

use Illuminate\Validation\ValidationException;
use Norea\Announce\Repositories\AnnouncementProductRepository;

class ComingSoon
{
    public function __construct(protected AnnouncementProductRepository $products) {}

    /** Determine the flag from persisted values, including an announced parent. */
    public function enabled(int $productId): bool
    {
        return $this->products->isAnnounced($productId);
    }

    /** Accept subscriptions only for an announcement visible in this storefront. */
    public function canSubscribe(int $productId): bool
    {
        return $this->visibleAnnouncementIds([$productId]) !== [];
    }

    /** Restrict storefront lookups to the product cards requested by the current page. */
    public function visibleAnnouncementIds(array $productIds): array
    {
        return $this->products->visibleAnnouncementIds($productIds);
    }

    public function guardCart(int $productId): void
    {
        if ($this->enabled($productId)) {
            throw ValidationException::withMessages(['product_id' => trans('announce::app.shop.unavailable')]);
        }
    }
}

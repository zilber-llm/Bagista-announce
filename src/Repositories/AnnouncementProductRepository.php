<?php

namespace Norea\Announce\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Product\Repositories\ProductRepository;

class AnnouncementProductRepository extends ProductRepository
{
    /** Filter products by their own announcement flag or their direct parent's flag. */
    protected function announcedQuery(): Builder
    {
        $attribute = app(AttributeRepository::class)->findOneByField('code', config('announce.attribute-code'));
        $query = $this->getModel()->newQuery();

        if (! $attribute) {
            return $query->whereRaw('1 = 0');
        }

        $flag = fn (Builder $values) => $values
            ->where('attribute_id', $attribute->id)
            ->where('boolean_value', true);

        return $query->where(fn (Builder $products) => $products
            ->whereHas('attribute_values', $flag)
            ->orWhereHas('parent.attribute_values', $flag));
    }

    /** Return the announcement status for one product, independently of storefront visibility. */
    public function isAnnounced(int $productId): bool
    {
        return $this->announcedQuery()->whereKey($productId)->exists();
    }

    /** Load explicit product cards in one bounded query plus eager loads. */
    public function announcedPage(): LengthAwarePaginator
    {
        return $this->announcedQuery()
            ->with(['attribute_values', 'attribute_family'])
            ->orderBy('id')
            ->paginate(12);
    }

    /** Return only products with the same visibility requirements as a storefront detail page. */
    public function visibleAnnouncementIds(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $channel = core()->getCurrentChannel();
        $locale = app()->getLocale();

        return $this->announcedQuery()
            ->whereKey($productIds)
            ->whereHas('channels', fn (Builder $channels) => $channels->whereKey($channel->id))
            ->with(['attribute_values', 'attribute_family'])
            ->get()
            ->filter(function ($product) use ($channel, $locale) {
                $attributes = $product->checkInLoadedFamilyAttributes()->keyBy('code');

                foreach (['status', 'visible_individually', 'url_key'] as $code) {
                    if (! ($attribute = $attributes->get($code)) || ! $product->getCustomAttributeValueFor($attribute, $channel->code, $locale)) {
                        return false;
                    }
                }

                return true;
            })
            ->modelKeys();
    }
}

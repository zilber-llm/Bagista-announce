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
        $name = app(AttributeRepository::class)->findOneByField('code', 'name');
        $channel = core()->getRequestedChannelCode();
        $locale = core()->getRequestedLocaleCodeInRequestedChannel();

        return $this->announcedQuery()
            ->with('attribute_values')
            ->orderBy('id')
            ->paginate(12)
            ->through(function ($product) use ($name, $channel, $locale) {
                $value = $name && $product->attribute_values->isNotEmpty()
                    ? $product->getCustomAttributeValueFor($name, $channel, $locale)
                    : null;

                $product->setAttribute('announce_display_name', $value ?: $product->sku);

                return $product;
            });
    }

    /** Return only products with the same visibility requirements as a storefront detail page. */
    public function visibleAnnouncementIds(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $channel = core()->getCurrentChannel();
        $locale = app()->getLocale();
        $required = ['status', 'visible_individually', 'url_key'];
        $attributes = app(AttributeRepository::class)->findWhereIn('code', $required)->keyBy('code');

        return $this->announcedQuery()
            ->whereKey($productIds)
            ->whereHas('channels', fn (Builder $channels) => $channels->whereKey($channel->id))
            ->with('attribute_values')
            ->get()
            ->filter(function ($product) use ($channel, $locale, $required, $attributes) {
                if ($product->attribute_values->isEmpty()) {
                    return false;
                }

                foreach ($required as $code) {
                    $attribute = $attributes->get($code);

                    if (
                        ! $attribute
                        || ! $product->getCustomAttributeValueFor($attribute, $channel->code, $locale)
                    ) {
                        return false;
                    }
                }

                return true;
            })
            ->modelKeys();
    }
}

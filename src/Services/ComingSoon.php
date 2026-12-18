<?php

namespace Norea\Announce\Services;

use Illuminate\Validation\ValidationException;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Product\Repositories\ProductAttributeValueRepository;
use Webkul\Product\Repositories\ProductRepository;

class ComingSoon
{
    public function __construct(
        protected ProductRepository $products,
        protected AttributeRepository $attributes,
        protected ProductAttributeValueRepository $values,
    ) {}

    /** Determine the flag from persisted values, including an announced parent. */
    public function enabled(int $productId): bool
    {
        $product = $this->products->find($productId);

        if (! $product) {
            return false;
        }

        $attribute = $this->attributes->findOneByField('code', config('announce.attribute-code'));

        return $attribute && $this->values->getModel()->newQuery()
            ->where('attribute_id', $attribute->id)
            ->whereIn('product_id', array_filter([$productId, $product->parent_id]))
            ->where('boolean_value', true)->exists();
    }

    public function guardCart(int $productId): void
    {
        if ($this->enabled($productId)) {
            throw ValidationException::withMessages(['product_id' => trans('announce::app.shop.unavailable')]);
        }
    }

    public function productIds(): array
    {
        $attribute = $this->attributes->findOneByField('code', config('announce.attribute-code'));

        return $attribute ? $this->values->getModel()->newQuery()
            ->where('attribute_id', $attribute->id)->where('boolean_value', true)
            ->distinct()->pluck('product_id')->all() : [];
    }
}

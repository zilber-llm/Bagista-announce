<?php

namespace Norea\Announce\Checkout;

use Illuminate\Support\Facades\Event;
use Norea\Announce\Services\ComingSoon;
use Webkul\Checkout\Contracts\Cart;
use Webkul\Checkout\Repositories\CartItemRepository;

class AnnouncementCartLines
{
    public function __construct(
        protected ComingSoon $comingSoon,
        protected CartItemRepository $items,
    ) {}

    /** Remove only affected selections from the exact cart being validated. */
    public function removeUnavailable(Cart $cart): bool
    {
        $items = $cart->all_items->keyBy('id');
        $lineIds = [];

        foreach ($items as $item) {
            if (! $this->comingSoon->enabled((int) $item->product_id)) {
                continue;
            }

            // Do not leave a partially valid configurable or bundle selection.
            while ($item->parent_id && ($parent = $items->get($item->parent_id))) {
                $item = $parent;
            }

            $lineIds[$item->id] = $item->id;
        }

        $removed = false;

        foreach ($lineIds as $id) {
            if (! $cart->items()->find($id)) {
                continue;
            }

            Event::dispatch('checkout.cart.delete.before', $id);

            if ($this->items->delete($id)) {
                $removed = true;

                Event::dispatch('checkout.cart.delete.after', $id);
            }
        }

        if ($removed) {
            $cart->shipping_rates()->delete();
            $cart->unsetRelation('shipping_rates');
            $cart->unsetRelation('items');
            $cart->unsetRelation('all_items');

            session()->flash('info', trans('shop::app.checkout.cart.inactive'));
        }

        return $removed;
    }
}

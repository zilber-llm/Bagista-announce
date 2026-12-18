<?php

namespace Norea\Announce\Checkout;

use Norea\Announce\Services\ComingSoon;
use Webkul\Checkout\Cart;

class AnnouncementCart extends Cart
{
    /** Remove lines that have become unavailable before Bagisto recalculates the basket. */
    public function validateItems(): bool
    {
        $removed = $this->removeAnnouncedLines();

        return parent::validateItems() && ! $removed;
    }

    /** Checkout checks errors before recalculating the basket, so use the remaining lines and totals. */
    public function getErrors(): array
    {
        if ($this->removeAnnouncedLines()) {
            $this->collectTotals();
        }

        return parent::getErrors();
    }

    protected function removeAnnouncedLines(): bool
    {
        if (! $cart = $this->getCart()) {
            return false;
        }

        $comingSoon = app(ComingSoon::class);
        $items = $cart->all_items->keyBy('id');
        $lineIds = [];

        foreach ($items as $item) {
            if (! $comingSoon->enabled((int) $item->product_id)) {
                continue;
            }

            // Remove the entire selection if any of its required components became unavailable.
            while ($item->parent_id && ($parent = $items->get($item->parent_id))) {
                $item = $parent;
            }

            $lineIds[$item->id] = $item->id;
        }

        $removed = false;

        foreach ($lineIds as $lineId) {
            $removed = $this->removeItem($lineId) || $removed;
        }

        if ($removed) {
            session()->flash('info', trans('shop::app.checkout.cart.inactive'));
        }

        return $removed;
    }

    /** Check composite selections before Bagisto writes any cart line. */
    protected function persistCartProducts(array $cartProducts, array $data): void
    {
        foreach ($cartProducts as $product) {
            app(ComingSoon::class)->guardCart((int) $product['product_id']);
        }

        parent::persistCartProducts($cartProducts, $data);
    }
}

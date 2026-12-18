<?php

namespace Norea\Announce\Checkout;

use Norea\Announce\Services\ComingSoon;
use Webkul\Checkout\Cart;

class AnnouncementCart extends Cart
{
    /** Check composite selections before Bagisto writes any cart line. */
    protected function persistCartProducts(array $cartProducts, array $data): void
    {
        foreach ($cartProducts as $product) {
            app(ComingSoon::class)->guardCart((int) $product['product_id']);
        }

        parent::persistCartProducts($cartProducts, $data);
    }
}

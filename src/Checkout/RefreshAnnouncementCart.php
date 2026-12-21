<?php

namespace Norea\Announce\Checkout;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Webkul\Checkout\Facades\Cart;

class RefreshAnnouncementCart
{
    public function __construct(protected AnnouncementCartLines $lines) {}

    /** Normalize availability before native checkout methods that inspect errors before collecting totals. */
    public function handle(Request $request, Closure $next): Response
    {
        $cart = Cart::getCart();

        if ($cart && $this->lines->removeUnavailable($cart)) {
            Cart::collectTotals();
        }

        return $next($request);
    }
}

<?php

namespace Norea\Announce\Checkout;

use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Norea\Announce\Services\ComingSoon;
use Webkul\Checkout\Contracts\Cart;
use Webkul\Checkout\Contracts\CartItem;
use Webkul\Checkout\Models\CartItemProxy;
use Webkul\Sales\Exceptions\InsufficientInventoryException;

class AnnouncementCartIntegration
{
    private const CHECKOUT_ROUTES = [
        'shop.api.checkout.cart.update',
        'shop.checkout.onepage.index',
        'shop.checkout.onepage.addresses.store',
        'shop.checkout.onepage.shipping_methods.store',
        'shop.checkout.onepage.payment_methods.store',
        'shop.checkout.onepage.orders.store',
        'stripe.standard.redirect',
    ];

    public function register(): void
    {
        // Use the active Concord cart-item model without replacing either native binding.
        // Saving (not just creating) also covers a previously added configurable/grouped line.
        $model = CartItemProxy::modelClass();
        $model::saving(function (CartItem $item): void {
            if ($item->cart_id && $item->product_id) {
                app(ComingSoon::class)->guardCart((int) $item->product_id);
            }
        });

        Event::listen('checkout.cart.add.before', fn ($id) => app(ComingSoon::class)->guardCart((int) $id));
        Event::listen('checkout.cart.validate.items.before', fn (Cart $cart) => app(AnnouncementCartLines::class)->removeUnavailable($cart));
        Event::listen('checkout.order.save.before', fn (array $data) => $this->assertOrderAvailable($data));

        // This runs for named routes even after Laravel loads a cached route collection.
        Event::listen(RouteMatched::class, function (RouteMatched $event): void {
            if (in_array($event->route->getName(), self::CHECKOUT_ROUTES, true)) {
                $event->route->middleware(RefreshAnnouncementCart::class);
            }
        });
    }

    /** Recheck a cart-backed order at the transactional native save boundary. */
    protected function assertOrderAvailable(array $data): void
    {
        if (empty($data['cart_id'])) {
            return;
        }

        $comingSoon = app(ComingSoon::class);
        $items = $data['items'] ?? [];

        while ($item = array_pop($items)) {
            if (! empty($item['product_id']) && $comingSoon->enabled((int) $item['product_id'])) {
                throw new InsufficientInventoryException(trans('announce::app.shop.unavailable'));
            }

            array_push($items, ...array_values($item['children'] ?? []));
        }
    }
}

<?php

namespace Norea\Announce\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Norea\Announce\Services\ComingSoon;
use Webkul\Theme\ViewRenderEventManager;

class EventServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen('bagisto.shop.products.view.before', function (ViewRenderEventManager $event) {
            if (! $event->getParam('announceNotifyInProductInformation')) {
                $this->addNotifyForm($event);
            }
        });

        Event::listen('norea.announce.shop.product-information', fn (ViewRenderEventManager $event) => $this->addNotifyForm($event));
    }

    protected function addNotifyForm(ViewRenderEventManager $event): void
    {
        $product = $event->getParam('product');

        if ($product && app(ComingSoon::class)->canSubscribe((int) $product->id)) {
            $event->addTemplate('announce::components.notify');
        }
    }
}

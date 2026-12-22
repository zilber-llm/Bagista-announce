<?php

namespace Norea\Announce\Providers;

use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Norea\Announce\Http\Middleware\ScopeAnnouncementMenu;
use Norea\Announce\Http\Middleware\ValidateAnnouncementConfiguration;
use Norea\Announce\Services\AnnouncementSettings;
use Norea\Announce\Services\ComingSoon;
use Webkul\Theme\ViewRenderEventManager;

class EventServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen('bagisto.admin.layout.content.before', function (ViewRenderEventManager $event): void {
            if (
                Route::has('admin.marketing.announcements.index')
                && auth('admin')->check()
                && bouncer()->hasPermission('marketing.announcements')
                && ! bouncer()->hasPermission('marketing')
            ) {
                $event->addTemplate('announce::admin.announcements.shortcut');
            }
        });

        Event::listen(RouteMatched::class, function (RouteMatched $event): void {
            if (str_starts_with((string) $event->route->getName(), 'admin.')) {
                $event->route->middleware(ScopeAnnouncementMenu::class);
            }

            if ($event->route->getName() === 'admin.configuration.store') {
                $event->route->middleware(ValidateAnnouncementConfiguration::class);
            }
        });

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

        if ($product && app(AnnouncementSettings::class)->enabled() && app(ComingSoon::class)->canSubscribe((int) $product->id)) {
            $event->addTemplate('announce::components.notify');
        }
    }
}

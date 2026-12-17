<?php

namespace Norea\Announce\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Norea\Announce\Checkout\AnnouncementCart;
use Norea\Announce\Services\ComingSoon;
use Norea\Announce\Support\AnnouncementMenu;
use Webkul\Checkout\Cart;
use Webkul\Core\Menu;

class AnnounceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Cart::class, AnnouncementCart::class);
        $this->app->bind(Menu::class, AnnouncementMenu::class);

        $this->mergeConfigFrom(__DIR__.'/../Config/announce.php', 'announce');

        if ($legacyCode = config('announce.attribute_code')) {
            config(['announce.attribute-code' => $legacyCode]);
        }

        $this->mergeConfigFrom(__DIR__.'/../Config/admin-menu.php', 'menu.admin');
        $this->mergeConfigFrom(__DIR__.'/../Config/acl.php', 'acl');

        $this->app->booting(function () {
            $this->app->make('concord')->registerModule(ModuleServiceProvider::class, [
                'migrations' => false, 'routes' => false, 'views' => false,
            ]);
        });
    }

    public function boot(): void
    {
        if (core()->version() !== '2.5.1') {
            throw new \RuntimeException('Announce supports Bagisto 2.5.1 only; see README compatibility.');
        }

        $this->loadRoutesFrom(__DIR__.'/../Routes/admin-routes.php');
        $this->loadRoutesFrom(__DIR__.'/../Routes/shop-routes.php');
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'announce');
        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'announce');

        RateLimiter::for('announce', fn ($request) => [
            Limit::perMinute(10)->by('announce-ip:'.$request->ip()),
            Limit::perHour(3)->by('announce-email:'.hash('sha256', mb_strtolower(trim(is_string($request->input('email')) ? $request->input('email') : '')))),
        ]);

        Event::listen('checkout.cart.add.before', fn ($productId) => app(ComingSoon::class)->guardCart((int) $productId));

        Event::listen('checkout.cart.validate.items.before', function ($cart) {
            foreach ($cart->all_items as $item) {
                app(ComingSoon::class)->guardCart((int) $item->product_id);
            }
        });

        View::composer('shop::products.view', function ($view) {
            $product = $view->getData()['product'] ?? null;

            if ($product && themes()->current()?->code === 'default' && app(ComingSoon::class)->enabled($product->id)) {
                $view->setPath(__DIR__.'/../Resources/views/shop/product.blade.php');
            }
        });

        View::composer('shop::components.products.card', function ($view) {
            if (themes()->current()?->code === 'default') {
                $view->with('comingSoonIds', app(ComingSoon::class)->productIds());
                $view->setPath(__DIR__.'/../Resources/views/shop/card.blade.php');
            }
        });

        $this->publishes([__DIR__.'/../Config/announce.php' => config_path('announce.php')], 'announce-config');
        $this->publishes([__DIR__.'/../Resources/views' => resource_path('views/vendor/announce')], 'announce-views');
    }
}

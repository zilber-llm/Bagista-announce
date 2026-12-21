<?php

namespace Norea\Announce\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Norea\Announce\Checkout\AnnouncementCart;
use Norea\Announce\Services\ComingSoon;
use Norea\Announce\Support\AnnouncementMenu;
use Norea\Announce\Support\HostCompatibility;
use Webkul\Checkout\Cart;
use Webkul\Core\Menu;
use Webkul\Theme\ViewRenderEventManager;

class AnnounceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/announce.php', 'announce');

        if ($legacyCode = config('announce.attribute_code')) {
            config(['announce.attribute-code' => $legacyCode]);
        }

        if (! HostCompatibility::supported()) {
            return;
        }

        $this->app->register(EventServiceProvider::class);

        $this->app->bind(Cart::class, AnnouncementCart::class);
        $this->app->bind(Menu::class, AnnouncementMenu::class);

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
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'announce');
        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'announce');

        if (! HostCompatibility::supported()) {
            $this->handleUnsupportedHost();

            return;
        }

        $this->loadRoutesFrom(__DIR__.'/../Routes/admin-routes.php');
        $this->loadRoutesFrom(__DIR__.'/../Routes/shop-routes.php');
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        RateLimiter::for('announce', fn ($request) => [
            Limit::perMinute(10)->by('announce-ip:'.$request->ip()),
            Limit::perHour(3)->by('announce-email:'.hash('sha256', mb_strtolower(trim(is_string($request->input('email')) ? $request->input('email') : '')))),
        ]);

        Event::listen('checkout.cart.add.before', fn ($productId) => app(ComingSoon::class)->guardCart((int) $productId));

        $this->app->booted(function () {
            View::prependNamespace('shop', __DIR__.'/../Resources/views/shop');
            View::getFinder()->flush();
        });

        $this->publishes([__DIR__.'/../Config/announce.php' => config_path('announce.php')], 'announce-config');
        $this->publishes([
            __DIR__.'/../Resources/views/components' => resource_path('views/vendor/announce/components'),
            __DIR__.'/../Resources/views/storefront' => resource_path('views/vendor/announce/storefront'),
        ], 'announce-views');
    }

    /** Leave the native shop, admin, and CLI available on an unverified host. */
    protected function handleUnsupportedHost(): void
    {
        $current = HostCompatibility::version();
        $supported = HostCompatibility::SUPPORTED;
        Log::warning('Bagisto Announce is inactive on this host version.', compact('current', 'supported'));

        Event::listen('bagisto.admin.layout.content.before', function (ViewRenderEventManager $event) use ($current, $supported): void {
            if (auth()->guard('admin')->check()) {
                $event->addTemplate('announce::admin.compatibility-notice', compact('current', 'supported'));
            }
        });

        // Protect existing flags where the native hook/schema still work.
        // Unsupported core internals must not bring ordinary checkout down.
        Event::listen('checkout.cart.add.before', static function ($productId): void {
            if (! is_int($productId) && ! (is_string($productId) && ctype_digit($productId))) {
                return;
            }

            try {
                app(ComingSoon::class)->guardCart((int) $productId);
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (\\Throwable) {
                // Inactive on unsupported schema. Admin notice explains the recovery.
            }
        });
    }
}

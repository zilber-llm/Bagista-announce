<?php

namespace Norea\Announce\Providers;

use Illuminate\Support\ServiceProvider;

class AnnounceServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../Routes/admin-routes.php');
        $this->loadRoutesFrom(__DIR__.'/../Routes/shop-routes.php');

        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'announce');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'announce');

        $this->registerAdminMenu();

        $this->publishes([
            __DIR__.'/../Config/announce.php' => config_path('announce.php'),
        ], 'announce-config');

        $this->publishes([
            __DIR__.'/../Resources/views' => resource_path('views/vendor/announce'),
        ], 'announce-views');
    }

    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/announce.php', 'announce');
    }

    /**
     * Append the "Announcements" item under the admin Marketing section.
     * Runs each request before the sidebar is built, so no core edit is needed.
     */
    protected function registerAdminMenu(): void
    {
        $menu = config('menu.admin', []);

        foreach ($menu as $item) {
            if (($item['key'] ?? null) === 'marketing.announcements') {
                return;
            }
        }

        $menu[] = [
            'key'   => 'marketing.announcements',
            'name'  => 'announce::app.menu.title',
            'route' => 'announce.admin.index',
            'sort'  => 5,
            'icon'  => '',
        ];

        config(['menu.admin' => $menu]);
    }
}

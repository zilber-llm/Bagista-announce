<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Norea\Announce\Support\HostCompatibility;
use Norea\Announce\Tests\TestCase;
use Webkul\Checkout\Cart;
use Webkul\Core\Menu;

uses(TestCase::class);

it('keeps the storefront available and the addon inactive on an unsupported Bagisto host', function () {
    expect(HostCompatibility::version())->toBe('2.5.2')
        ->and(HostCompatibility::supported())->toBeFalse()
        ->and(Route::has('shop.announce.card-status'))->toBeFalse()
        ->and(Route::has('admin.marketing.announcements.index'))->toBeFalse()
        ->and(app(Cart::class)::class)->toBe(Cart::class)
        ->and(app(Menu::class)::class)->toBe(Menu::class);
    $this->get(route('shop.home.index'))->assertOk()->assertDontSee('Bagisto Announce is inactive');
    expect(Artisan::call('route:list', ['--json' => true]))->toBe(0);
});

it('keeps guest admin sign-in available without displaying an internal warning', function () {
    $this->get(route('admin.session.create'))->assertOk()->assertDontSee('Bagisto Announce is inactive');
});

it('renders a notice for an authenticated admin without changing native navigation', function () {
    $this->loginAsAdmin();
    $this->get(route('admin.dashboard.index'))->assertOk()
        ->assertSee('Bagisto Announce is inactive on this host version (2.5.2)')
        ->assertSee('This release supports 2.5.1');
});

<?php

use Illuminate\Support\Facades\Route;
use Norea\Announce\Tests\TestCase;

uses(TestCase::class);

it('requires every extension admin route to be mapped to a native ACL permission', function () {
    $declared = collect(config('acl'))->filter(fn ($row) => str_starts_with((string) ($row['name'] ?? ''), 'announce::'));
    $protected = $declared->flatMap(fn ($row) => (array) $row['route'])->unique()->sort()->values();
    $actual = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => $route->getName())
        ->filter(fn ($name) => is_string($name) && str_starts_with($name, 'admin.marketing.announcements.'))
        ->unique()->sort()->values();
    expect($actual)->not->toBeEmpty()
        ->and($protected->all())->toBe($actual->all());
});

it('denies every discovered extension admin action for guests and administrators without permission', function () {
    $product = $this->announcedProduct();
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.marketing.announcements.'));
    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $params = [];
        foreach ($route->parameterNames() as $parameter) {
            expect($parameter)->toBe('product', 'Add a legitimate fixture for new route parameter '.$parameter);
            $params[$parameter] = $product->id;
        }
        $url = route($route->getName(), $params);
        $method = collect($route->methods())->first(fn ($method) => $method !== 'HEAD');
        $this->call($method, $url)->assertRedirect(route('admin.session.create'));
    }

    $this->loginAsAdminWithPermissions(['dashboard']);
    foreach ($routes as $route) {
        $params = array_fill_keys($route->parameterNames(), $product->id);
        $method = collect($route->methods())->first(fn ($method) => $method !== 'HEAD');
        $this->call($method, route($route->getName(), $params))->assertUnauthorized();
    }
});

it('requires native menu entries for navigable ACL permissions rather than substituting shortcuts', function () {
    $acl = collect(config('acl'))->filter(fn ($row) => str_starts_with((string) ($row['name'] ?? ''), 'announce::'));
    $menu = collect(config('menu.admin'))->keyBy('key');
    expect($acl)->not->toBeEmpty();
    foreach ($acl as $permission) {
        $index = collect((array) $permission['route'])->first(fn ($route) => str_ends_with($route, '.index'));
        if ($index) {
            expect($menu->has($permission['key']))->toBeTrue('Native menu missing: '.$permission['key']);
            expect($menu[$permission['key']]['route'])->toBe($index);
        }
    }
});

<?php

use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Norea\Announce\Tests\TestCase;
use Webkul\Checkout\Facades\Cart;
use Webkul\Theme\Facades\Themes;
use Webkul\Theme\Themes as ThemeRegistry;

uses(TestCase::class);

it('keeps both theme overrides first and still guards purchasing on the server', function () {
    config(['themes.shop.announce-test' => [
        'name' => 'Announce test',
        'views_namespace' => 'announce-test-theme',
    ]]);
    View::addNamespace('announce-test-theme', __DIR__.'/../Fixtures/theme');
    Themes::swap(new ThemeRegistry);

    themes()->set('default');
    expect(view('shop::products.view', ['product' => $this->announcedProduct()])->getPath())
        ->toEndWith('/src/Resources/views/shop/products/view.blade.php');

    themes()->set('announce-test');

    $product = $this->announcedProduct();
    $detail = view('shop::products.view', ['product' => $product])->render();

    expect($detail)->toContain('Custom product detail', '<v-announce-notify ')
        ->and(view('shop::components.products.card')->render())->toContain('Custom product card')
        ->and(fn () => Cart::addProduct($product, ['product_id' => $product->id, 'quantity' => 1]))
        ->toThrow(ValidationException::class);

    themes()->set('default');

    expect(view('shop::components.products.card')->getPath())
        ->toEndWith('/src/Resources/views/shop/components/products/card.blade.php');
});

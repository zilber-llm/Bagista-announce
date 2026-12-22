<?php

use Norea\Announce\Tests\TestCase;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Checkout\Facades\Cart;
use Webkul\Product\Helpers\Indexers\Inventory;
use Webkul\Product\Repositories\ProductAttributeValueRepository;

uses(TestCase::class);

dataset('cart revalidation transitions', function () {
    foreach (['single', 'mixed'] as $basket) {
        foreach (['read', 'update', 'add'] as $entry) {
            yield "$basket-$entry" => [$basket, $entry];
        }
    }
});

it('preserves ordinary shopping through every stale-cart revalidation entrypoint', function (string $basket, string $entry) {
    $ordinary = $this->createSimpleProduct();
    $future = $this->createSimpleProduct();
    $next = $this->createSimpleProduct();
    app(Inventory::class)->reindexRows(collect([$ordinary, $future, $next]));
    $add = route('shop.api.checkout.cart.store');
    $index = route('shop.api.checkout.cart.index');
    if ($basket === 'mixed') {
        $this->postJson($add, ['product_id' => $ordinary->id, 'quantity' => 1])->assertOk();
    }
    $this->postJson($add, ['product_id' => $future->id, 'quantity' => 1])->assertOk();
    $cart = Cart::getCart();
    $healthy = $cart->items->firstWhere('product_id', $ordinary->id);
    $stale = $cart->items->firstWhere('product_id', $future->id);
    $attribute = app(AttributeRepository::class)->findOneByField('code', 'coming_soon');
    app(ProductAttributeValueRepository::class)->create([
        'product_id' => $future->id, 'attribute_id' => $attribute->id, 'boolean_value' => true,
        'unique_id' => $future->id.'|'.$attribute->id,
    ]);
    $response = match ($entry) {
        'read' => $this->getJson($index),
        'update' => $this->putJson(route('shop.api.checkout.cart.update'), ['qty' => [($healthy ?? $stale)->id => 2]]),
        'add' => $this->postJson($add, ['product_id' => $next->id, 'quantity' => 1]),
    };
    $response->assertOk();
    $this->assertDatabaseMissing('cart_items', ['cart_id' => $cart->id, 'product_id' => $future->id]);
    if ($basket === 'mixed') {
        $this->assertDatabaseHas('cart_items', ['cart_id' => $cart->id, 'product_id' => $ordinary->id]);
    }
    $this->getJson($index)->assertOk();
    $this->postJson($add, ['product_id' => $next->id, 'quantity' => 1])->assertOk();
})->with('cart revalidation transitions');

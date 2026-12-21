<?php

use Illuminate\Support\Facades\Facade;
use Norea\Announce\Tests\TestCase;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Checkout\Cart as NativeCart;
use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Repositories\CartItemRepository;
use Webkul\Product\Helpers\Indexers\Inventory;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductAttributeValueRepository;
use Webkul\Sales\Models\Order;
use Webkul\Shop\Tests\Concerns\AuthHelpers;
use Webkul\Shop\Tests\Concerns\CartHelpers;
use Webkul\Shop\Tests\Concerns\CheckoutHelpers;

uses(TestCase::class, AuthHelpers::class, CartHelpers::class, CheckoutHelpers::class);

class ReviewNativeCartDecorator extends NativeCart {}

class ReviewNativeCartItemsDecorator extends CartItemRepository {}

function reviewConfigurableProduct(TestCase $test): Product
{
    $parent = $test->createProduct('configurable');
    $variant = $test->createSimpleProduct();
    $variant->update(['parent_id' => $parent->id]);

    return $parent->fresh()->load('variants');
}

function reviewGroupedProduct(TestCase $test): Product
{
    $parent = $test->createProduct('grouped');

    foreach ([0, 1] as $sortOrder) {
        $member = $test->createSimpleProduct();
        $parent->grouped_products()->create([
            'associated_product_id' => $member->id,
            'sort_order' => $sortOrder,
            'qty' => 1,
        ]);
    }

    return $parent->fresh();
}

it('leaves the native Bagisto cart and ordinary order placement installed', function () {
    expect(get_class(app(NativeCart::class)))->toBe(NativeCart::class)
        ->and(get_class(Cart::getFacadeRoot()))->toBe(NativeCart::class);

    $ordinary = $this->createSimpleProduct();
    app(Inventory::class)->reindexRows(collect([$ordinary]));

    $buyer = $this->loginAsCustomer();
    $cartId = $this->prepareCartForCheckout($ordinary);
    $this->postJson(route('shop.checkout.onepage.orders.store'))->assertOk()
        ->assertJsonPath('data.redirect_url', route('shop.checkout.onepage.success'));

    $order = Order::query()->where('cart_id', $cartId)->sole();
    expect((int) $order->customer_id)->toBe((int) $buyer->id)
        ->and((int) $order->items()->sole()->product_id)->toBe((int) $ordinary->id);
});

it('rejects announced components atomically without taking over merchant cart or repository bindings', function () {
    app()->bind(NativeCart::class, ReviewNativeCartDecorator::class);
    app()->bind(CartItemRepository::class, ReviewNativeCartItemsDecorator::class);
    Facade::clearResolvedInstance(NativeCart::class);
    expect(Cart::getFacadeRoot())->toBeInstanceOf(ReviewNativeCartDecorator::class)
        ->and(app(CartItemRepository::class))->toBeInstanceOf(ReviewNativeCartItemsDecorator::class);

    $ordinary = $this->createSimpleProduct();
    $configurable = reviewConfigurableProduct($this);
    $variant = $configurable->variants->firstOrFail();
    $grouped = reviewGroupedProduct($this);
    $groupedIds = $grouped->grouped_products->pluck('associated_product_id')->all();
    app(Inventory::class)->reindexRows(collect([$ordinary, $configurable, $variant, $grouped]));

    $attribute = app(AttributeRepository::class)->findOneByField('code', 'coming_soon');
    foreach ([$variant->id, $groupedIds[1]] as $id) {
        app(ProductAttributeValueRepository::class)->create([
            'product_id' => $id,
            'attribute_id' => $attribute->id,
            'boolean_value' => true,
            'unique_id' => $id.'|'.$attribute->id,
        ]);
    }

    $this->addProductToCart($ordinary->id)->assertOk();
    $cartId = Cart::getCart()->id;
    $this->postJson(route('shop.api.checkout.cart.store'), [
        'product_id' => $configurable->id,
        'selected_configurable_option' => $variant->id,
        'quantity' => 1,
    ])->assertBadRequest();
    $this->postJson(route('shop.api.checkout.cart.store'), [
        'product_id' => $grouped->id,
        'qty' => array_fill_keys($groupedIds, 1),
    ])->assertBadRequest();

    $this->getJson(route('shop.api.checkout.cart.index'))->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.product_url_key', $ordinary->url_key);
    foreach ([$configurable->id, $variant->id, ...$groupedIds] as $id) {
        $this->assertDatabaseMissing('cart_items', ['cart_id' => $cartId, 'product_id' => $id]);
    }
});

it('rejects re-adding a selected component already in a basket, then removes only the stale selection', function () {
    $ordinary = $this->createSimpleProduct();
    $configurable = reviewConfigurableProduct($this);
    $variant = $configurable->variants->firstOrFail();
    app(Inventory::class)->reindexRows(collect([$ordinary, $configurable, $variant]));

    $this->addProductToCart($ordinary->id)->assertOk();
    $this->addConfigurableProductToCart($configurable)->assertOk()->assertJsonCount(2, 'data.items');
    $cartId = Cart::getCart()->id;

    $attribute = app(AttributeRepository::class)->findOneByField('code', 'coming_soon');
    app(ProductAttributeValueRepository::class)->create([
        'product_id' => $variant->id,
        'attribute_id' => $attribute->id,
        'boolean_value' => true,
        'unique_id' => $variant->id.'|'.$attribute->id,
    ]);

    $this->addConfigurableProductToCart($configurable)->assertBadRequest();
    $this->getJson(route('shop.api.checkout.cart.index'))->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.product_url_key', $ordinary->url_key);
    $this->assertDatabaseMissing('cart_items', ['cart_id' => $cartId, 'product_id' => $variant->id]);
});

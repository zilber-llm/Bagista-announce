<?php

use Norea\Announce\Tests\TestCase;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Checkout\Facades\Cart;
use Webkul\Product\Helpers\Indexers\Inventory;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductAttributeValueRepository;

uses(TestCase::class);

function markCartReviewProductComingSoon(Product $product): void
{
    $attribute = app(AttributeRepository::class)->findOneByField('code', 'coming_soon');
    app(ProductAttributeValueRepository::class)->create([
        'product_id' => $product->id,
        'attribute_id' => $attribute->id,
        'boolean_value' => true,
        'unique_id' => $product->id.'|'.$attribute->id,
    ]);
}

it('keeps shopping and the remaining cart working after an item changes to Coming Soon', function () {
    $ordinary = $this->createSimpleProduct();
    $future = $this->createSimpleProduct();
    $next = $this->createSimpleProduct();
    app(Inventory::class)->reindexRows(collect([$ordinary, $future, $next]));

    $add = route('shop.api.checkout.cart.store');
    $index = route('shop.api.checkout.cart.index');
    $this->postJson($add, ['product_id' => $ordinary->id, 'quantity' => 1])->assertOk();
    $this->postJson($add, ['product_id' => $future->id, 'quantity' => 1])->assertOk()
        ->assertJsonCount(2, 'data.items');
    $cartId = Cart::getCart()->id;

    markCartReviewProductComingSoon($future);

    $remaining = $this->getJson($index)->assertOk()
        ->assertJsonPath('message', trans('shop::app.checkout.cart.inactive'))
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.product_url_key', $ordinary->url_key);
    $this->assertDatabaseMissing('cart_items', ['cart_id' => $cartId, 'product_id' => $future->id]);

    $this->putJson(route('shop.api.checkout.cart.update'), [
        'qty' => [$remaining->json('data.items.0.id') => 2],
    ])->assertOk()->assertJsonPath('data.items.0.quantity', 2);
    $this->postJson($add, ['product_id' => $next->id, 'quantity' => 1])->assertOk()
        ->assertJsonCount(2, 'data.items');
});

it('removes a configurable line and its stored child together when that variant becomes Coming Soon', function () {
    $ordinary = $this->createSimpleProduct();
    $parent = $this->createConfigurableProduct();
    $variant = $parent->variants->firstOrFail();
    app(Inventory::class)->reindexRows(collect([$ordinary, $variant, $parent]));

    $add = route('shop.api.checkout.cart.store');
    $this->postJson($add, ['product_id' => $ordinary->id, 'quantity' => 1])->assertOk();
    $this->postJson($add, [
        'product_id' => $parent->id,
        'selected_configurable_option' => $variant->id,
        'quantity' => 1,
    ])->assertOk()->assertJsonCount(2, 'data.items');
    $cartId = Cart::getCart()->id;
    $this->assertDatabaseHas('cart_items', ['cart_id' => $cartId, 'product_id' => $variant->id]);

    markCartReviewProductComingSoon($variant);

    $this->getJson(route('shop.api.checkout.cart.index'))->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.product_url_key', $ordinary->url_key);
    $this->assertDatabaseMissing('cart_items', ['cart_id' => $cartId, 'product_id' => $parent->id]);
    $this->assertDatabaseMissing('cart_items', ['cart_id' => $cartId, 'product_id' => $variant->id]);
});

it('returns a normal empty basket at checkout when its only product became Coming Soon', function () {
    $future = $this->createSimpleProduct();
    app(Inventory::class)->reindexRows(collect([$future]));
    $this->postJson(route('shop.api.checkout.cart.store'), [
        'product_id' => $future->id, 'quantity' => 1,
    ])->assertOk();
    $cartId = Cart::getCart()->id;

    markCartReviewProductComingSoon($future);

    $this->postJson(route('shop.checkout.onepage.orders.store'))->assertOk()
        ->assertJsonPath('data.redirect_url', route('shop.checkout.cart.index'));
    $this->assertDatabaseMissing('cart_items', ['cart_id' => $cartId, 'product_id' => $future->id]);
    $this->assertDatabaseMissing('orders', ['cart_id' => $cartId]);
});

it('activates only the current menu section for a restricted administrator', function () {
    $this->loginAsAdminWithPermissions(['dashboard', 'marketing.announcements']);

    $this->get(route('admin.dashboard.index'))->assertOk();
    $items = menu()->getItems('admin');
    expect($items->firstWhere('key', 'dashboard')->isActive())->toBeTrue()
        ->and($items->firstWhere('key', 'marketing')->isActive())->toBeFalse()
        ->and(menu()->getCurrentActiveMenu('admin')->key)->toBe('dashboard');

    $this->get(route('admin.marketing.announcements.index'))->assertOk();
    $items = menu()->getItems('admin');
    expect($items->firstWhere('key', 'dashboard')->isActive())->toBeFalse()
        ->and($items->firstWhere('key', 'marketing')->isActive())->toBeTrue()
        ->and(menu()->getCurrentActiveMenu('admin')->key)->toBe('marketing.announcements');

    $this->get(route('admin.marketing.announcements.subscribers', $this->announcedProduct()->id))->assertOk();
    expect(menu()->getCurrentActiveMenu('admin')->key)->toBe('marketing.announcements');
});

it('renders Notify Me in product information rather than above the breadcrumbs', function () {
    $product = $this->announcedProduct();
    app(Inventory::class)->reindexRows(collect([$product]));

    $html = $this->get(route('shop.product_or_category.index', $product->url_key))->assertOk()->getContent();

    expect($html)->toMatch('/<section[^>]*data-announce-product-information[^>]*>.*?<\/v-product>.*?<v-announce-notify .*?<\/section>/s')
        ->and(substr_count($html, '<v-announce-notify '))->toBe(1);
});

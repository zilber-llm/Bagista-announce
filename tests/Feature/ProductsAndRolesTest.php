<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Norea\Announce\Models\Subscriber;
use Norea\Announce\Services\ComingSoon;
use Norea\Announce\Services\ComingSoonAttribute;
use Norea\Announce\Tests\TestCase;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Models\CartItem;
use Webkul\Product\Helpers\Indexers\Inventory;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;

uses(TestCase::class);

it('repairs attribute metadata without changing existing product values and retains it on rollback', function () {
    $product = $this->announcedProduct();
    $attributes = app(AttributeRepository::class);
    $attribute = $attributes->findOneByField('code', 'coming_soon');
    $attributes->update(['type' => 'boolean', 'default_value' => '1', 'is_user_defined' => 0], $attribute->id);
    app(ComingSoonAttribute::class)->install();
    $attribute = $attributes->find($attribute->id);
    expect((string) $attribute->default_value)->toBe('0')->and($attribute->is_user_defined)->toBeTrue()
        ->and(app(ComingSoon::class)->enabled($product->id))->toBeTrue();
    $migration = require __DIR__.'/../../src/Database/Migrations/2026_12_17_000004_repair_coming_soon_attribute.php';
    $migration->down();
    expect(app(ComingSoon::class)->enabled($product->id))->toBeTrue();
});

it('keeps an unchanged ordinary product purchasable and rejects announced products', function () {
    $ordinary = $this->createSimpleProduct();
    app(ProductRepository::class)->update([
        'channel' => core()->getCurrentChannelCode(), 'locale' => app()->getLocale(),
        'sku' => $ordinary->sku, 'name' => $ordinary->name,
        'status' => $ordinary->status, 'price' => $ordinary->price, 'weight' => $ordinary->weight,
        'manage_stock' => $ordinary->manage_stock, 'visible_individually' => $ordinary->visible_individually,
    ], $ordinary->id);
    expect(app(ComingSoon::class)->enabled($ordinary->id))->toBeFalse();
    app(Inventory::class)->reindexRows(collect([$ordinary]));
    $ordinary = $ordinary->fresh();
    Cart::addProduct($ordinary, ['product_id' => $ordinary->id, 'quantity' => 1]);
    expect(Cart::getCart()->items)->toHaveCount(1);
    $announced = $this->announcedProduct();
    expect(fn () => Cart::addProduct($announced, ['product_id' => $announced->id, 'quantity' => 1]))->toThrow(ValidationException::class);
});

it('guards announced variants through their parent', function () {
    $parent = $this->announcedProduct();
    $variant = $this->createSimpleProduct();
    $variant->update(['parent_id' => $parent->id]);
    expect(fn () => Event::dispatch('checkout.cart.add.before', $variant->id))->toThrow(ValidationException::class);
});

it('redirects an admin guest', function () {
    $this->get(route('admin.marketing.announcements.index'))->assertRedirect(route('admin.session.create'));
    $this->post(route('admin.marketing.announcements.send'))->assertRedirect(route('admin.session.create'));
});

it('permits a full administrator and the announcements role', function () {
    $this->loginAsAdmin();
    $this->get(route('admin.marketing.announcements.index'))->assertOk();
    $this->loginAsAdminWithPermissions(['marketing.announcements']);
    $this->get(route('admin.marketing.announcements.index'))->assertOk();
});

it('denies a restricted role through direct read and write routes', function () {
    $this->loginAsAdminWithPermissions(['catalog.products']);
    $this->get(route('admin.marketing.announcements.index'))->assertUnauthorized();
    $this->post(route('admin.marketing.announcements.send'))->assertUnauthorized();
    $this->post(route('admin.marketing.announcements.subscribers.update'))->assertUnauthorized();
});

it('serves the subscriber datagrid and scoped sent editor to an authorized role', function () {
    $this->loginAsAdminWithPermissions(['marketing.announcements']);
    $product = $this->announcedProduct();
    $subscriber = Subscriber::create(['product_id' => $product->id, 'email' => 'edit@example.test']);
    $this->getJson(route('admin.marketing.announcements.subscribers', $product->id), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertJsonPath('records.0.id', $subscriber->id);
    $this->get(route('admin.marketing.announcements.subscribers', ['product' => $product->id, 'subscriber' => $subscriber->id]))->assertOk();
    $this->post(route('admin.marketing.announcements.subscribers.update'), [
        'product_id' => $product->id, 'ids' => [$subscriber->id], 'sent' => [$subscriber->id],
    ])->assertRedirect();
    expect($subscriber->fresh()->notified_at)->not->toBeNull()->and($subscriber->fresh()->confirmed_at)->toBeNull();
    $this->post(route('admin.marketing.announcements.subscribers.update'), [
        'product_id' => $product->id, 'ids' => [$subscriber->id],
    ])->assertRedirect();
    expect($subscriber->fresh()->notified_at)->toBeNull();
});

it('refuses a coming-soon child selected through an ordinary grouped product before persisting lines', function () {
    $announced = $this->announcedProduct();
    app(Inventory::class)->reindexRows(collect([$announced]));
    $parent = Product::factory()->create(['type' => 'grouped']);
    $parent->channels()->sync([core()->getCurrentChannel()->id]);
    $parent->grouped_products()->create(['associated_product_id' => $announced->id, 'sort_order' => 0, 'qty' => 1]);
    expect(fn () => Cart::addProduct($parent, ['qty' => [$announced->id => 1]]))->toThrow(ValidationException::class);
    expect(CartItem::whereIn('product_id', [$parent->id, $announced->id])->exists())->toBeFalse();
});

it('keeps Coming Soon off through the standard admin product create and repeated save routes', function () {
    $product = $this->storeAndUpdateSimpleProduct();
    expect(app(ComingSoon::class)->enabled($product->id))->toBeFalse();
    $data = [
        'sku' => $product->sku, 'name' => $product->name, 'url_key' => $product->url_key,
        'description' => $product->description, 'short_description' => $product->short_description,
        'price' => $product->price, 'weight' => $product->weight, 'status' => 1,
        'channel' => core()->getDefaultChannelCode(), 'locale' => app()->getLocale(),
        'visible_individually' => 1, 'guest_checkout' => 1, 'new' => 1, 'featured' => 1,
        'coming_soon' => 0, 'inventories' => [1 => 100],
    ];
    $this->putJson(route('admin.catalog.products.update', $product->id), $data)->assertRedirect(route('admin.catalog.products.index'));
    expect(app(ComingSoon::class)->enabled($product->id))->toBeFalse();
});

it('replaces purchase controls on the standard theme while preserving enabled Buy Now for ordinary products', function () {
    $this->setConfig('catalog.products.product_view_page.buy_now_button_display', '1');
    $ordinary = $this->createSimpleProduct();
    $announced = $this->announcedProduct();
    app(Inventory::class)->reindexRows(collect([$ordinary, $announced]));
    $normal = $this->get(route('shop.product_or_category.index', $ordinary->url_key))->assertOk()->getContent();
    $coming = $this->get(route('shop.product_or_category.index', $announced->url_key))->assertOk()->getContent();
    preg_match('/<script[^>]+id="v-product-template"[^>]*>(.*?)<\/script>/s', $normal, $normalTemplate);
    preg_match('/<script[^>]+id="v-product-template"[^>]*>(.*?)<\/script>/s', $coming, $comingTemplate);
    expect($normalTemplate[1])->toContain('Add To Cart')->toContain('Buy Now');
    expect($normal)->not->toContain('<v-announce-notify ');
    expect(substr_count($coming, '<v-announce-notify '))->toBe(1);
    expect($comingTemplate[1])->not->toContain('Add To Cart')->not->toContain('Buy Now')->not->toContain('v-announce-notify');
    expect(view('shop::components.products.card')->getPath())->toEndWith('/src/Resources/views/shop/components/products/card.blade.php');
});

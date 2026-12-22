<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Norea\Announce\Jobs\SendConfirmation;
use Norea\Announce\Services\ComingSoon;
use Norea\Announce\Tests\TestCase;
use Webkul\Attribute\Repositories\AttributeRepository;

uses(TestCase::class);

dataset('product eligibility state space', function () {
    foreach (['ordinary', 'explicit', 'inherited', 'both'] as $source) {
        foreach ([false, true] as $enabled) {
            foreach ([false, true] as $visible) {
                foreach ([false, true] as $assigned) {
                    yield "$source enabled=".(int) $enabled.' visible='.(int) $visible.' channel='.(int) $assigned => [$source, $enabled, $visible, $assigned];
                }
            }
        }
    }
});

it('uses one product eligibility contract across the shop, API and purchase guard', function (string $source, bool $enabled, bool $visible, bool $assigned) {
    Queue::fake();
    $product = in_array($source, ['explicit', 'both'], true) ? $this->announcedProduct() : $this->createSimpleProduct();

    if (in_array($source, ['inherited', 'both'], true)) {
        $parent = $this->announcedProduct();
        $parent->update(['type' => 'configurable']);
        $product->update(['parent_id' => $parent->id]);
    }

    foreach (['status' => $enabled, 'visible_individually' => $visible] as $code => $value) {
        $attribute = app(AttributeRepository::class)->findOneByField('code', $code);
        $product->attribute_values()->where('attribute_id', $attribute->id)->update(['boolean_value' => $value]);
    }

    if (! $assigned) {
        $product->channels()->detach(core()->getCurrentChannel()->id);
    }

    $coming = $source !== 'ordinary';
    $eligible = $coming && $enabled && $visible && $assigned;
    $service = app(ComingSoon::class);
    expect($service->enabled($product->id))->toBe($coming)
        ->and($service->canSubscribe($product->id))->toBe($eligible)
        ->and($service->visibleAnnouncementIds([$product->id]))->toBe($eligible ? [$product->id] : []);

    $email = 'invariant-'.$product->id.'@example.test';
    $response = $this->postJson(route('shop.announce.notify'), ['product_id' => $product->id, 'email' => $email]);
    if ($eligible) {
        $response->assertOk();
        $this->assertDatabaseHas('announce_subscribers', ['product_id' => $product->id, 'email' => $email, 'confirmed_at' => null]);
        Queue::assertPushed(SendConfirmation::class, 1);
    } else {
        $response->assertUnprocessable();
        $this->assertDatabaseMissing('announce_subscribers', ['product_id' => $product->id, 'email' => $email]);
        Queue::assertNotPushed(SendConfirmation::class);
    }

    if ($coming) {
        expect(fn () => Event::dispatch('checkout.cart.add.before', $product->id))->toThrow(ValidationException::class);
    } else {
        $service->guardCart($product->id);
    }
})->with('product eligibility state space');

<?php

namespace Norea\Announce\Tests;

use Webkul\Admin\Tests\Concerns\AdminTestBench;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Product\Repositories\ProductAttributeValueRepository;
use Webkul\Product\Tests\Concerns\ProductTestBench;

abstract class TestCase extends \Tests\TestCase
{
    use AdminTestBench, ProductTestBench;

    protected function setUp(): void
    {
        parent::setUp();

        if (! str_starts_with(config('database.connections.mysql.database'), 'announce_')) {
            throw new \RuntimeException('Tests require a disposable database named announce_*.');
        }

        config(['mail.default' => 'array', 'mail.from' => ['address' => 'announcements@example.test', 'name' => 'Announce Tests'], 'app.url' => 'http://localhost']);
    }

    public function announcedProduct()
    {
        $product = $this->createSimpleProduct();
        $attribute = app(AttributeRepository::class)->findOneByField('code', 'coming_soon');
        app(ProductAttributeValueRepository::class)->create([
            'product_id' => $product->id, 'attribute_id' => $attribute->id,
            'boolean_value' => true, 'unique_id' => $product->id.'|'.$attribute->id,
        ]);

        return $product->fresh();
    }
}

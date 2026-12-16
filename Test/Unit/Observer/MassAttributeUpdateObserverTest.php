<?php
namespace Kangaroorewards\Core\Test\Unit\Observer;

use Kangaroorewards\Core\Test\Unit\Support\ProductStateTestCase;

class MassAttributeUpdateObserverTest extends ProductStateTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->lookup->products = [
            1 => ['sku' => 'SIMPLE-1', 'type_id' => 'simple'],
            2 => ['sku' => 'SHIRT', 'type_id' => 'configurable'],
            3 => ['sku' => 'SHIRT-RED', 'type_id' => 'simple'],
        ];
    }

    public function testMassPriceUpdateReportsTheSimpleAndVariantSkus()
    {
        $this->massUpdateObserver()->execute($this->event([
            'attributes_data' => ['price' => '9.99'],
            'product_ids' => [1, 2, 3],
            'store_id' => 0,
        ]));
        $this->dispatcher->flush();

        $this->assertSame(['SIMPLE-1', 'SHIRT-RED'], $this->client->skus());
    }

    public function testMassUpdateOfOtherAttributesIsIgnored()
    {
        $this->massUpdateObserver()->execute($this->event([
            'attributes_data' => ['meta_title' => 'x'],
            'product_ids' => [1],
            'store_id' => 0,
        ]));
        $this->dispatcher->flush();

        $this->assertSame([], $this->client->sent);
    }
}

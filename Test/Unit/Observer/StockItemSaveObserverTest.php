<?php
namespace Kangaroorewards\Core\Test\Unit\Observer;

use Kangaroorewards\Core\Test\Unit\Support\ProductStateTestCase;

class StockItemSaveObserverTest extends ProductStateTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->lookup->products = [
            10 => ['sku' => 'SKU-10', 'type_id' => 'simple'],
            20 => ['sku' => 'SHIRT', 'type_id' => 'configurable'],
        ];
    }

    private function saveStock(array $item, array $original)
    {
        $this->stockItemObserver()->execute($this->event(['item' => $this->stockItem($item, $original)]));
        $this->dispatcher->flush();
    }

    public function testInventoryDecreaseSendsAnEvent()
    {
        $this->saveStock(
            ['product_id' => 10, 'qty' => '3.0000', 'is_in_stock' => 1],
            ['qty' => '5.0000', 'is_in_stock' => 1]
        );

        $this->assertSame(['SKU-10'], $this->client->skus());
        $this->assertSame('1', $this->client->sent[0]['storeId']);
    }

    public function testOutOfStockToInStockSendsAnEvent()
    {
        $this->saveStock(
            ['product_id' => 10, 'qty' => '25.0000', 'is_in_stock' => 1],
            ['qty' => '0.0000', 'is_in_stock' => 0]
        );

        $this->assertSame(['SKU-10'], $this->client->skus());
    }

    public function testUnchangedStockItemIsNotReported()
    {
        $this->saveStock(
            ['product_id' => 10, 'qty' => '5.0000', 'is_in_stock' => 1],
            ['qty' => '5', 'is_in_stock' => '1']
        );

        $this->assertSame([], $this->client->sent);
    }

    public function testStockItemWithoutHistoryIsReportedAsFirstSynchronization()
    {
        $this->saveStock(['product_id' => 10, 'qty' => '5', 'is_in_stock' => 1], []);

        $this->assertSame(['SKU-10'], $this->client->skus());
        $this->assertSame(['domain', 'storeId', 'sku', 'occurredAt', 'qty'], array_keys($this->client->sent[0]));
        $this->assertSame('5', $this->client->sent[0]['qty']);
    }

    public function testConfigurableParentStockIsSkipped()
    {
        $this->saveStock(['product_id' => 20, 'qty' => '0', 'is_in_stock' => 0], ['qty' => '4', 'is_in_stock' => 1]);

        $this->assertSame([], $this->client->sent);
    }

    public function testStockChangeUsesTheCurrentStoreOfTheRequest()
    {
        $this->storeManager->currentStoreId = 2;

        $this->saveStock(['product_id' => 10, 'qty' => '1', 'is_in_stock' => 1], ['qty' => '2', 'is_in_stock' => 1]);

        $this->assertSame('2', $this->client->sent[0]['storeId']);
        $this->assertSame('https://other.example.com/', $this->client->sent[0]['domain']);
    }

    public function testUnknownProductIsIgnored()
    {
        $this->saveStock(['product_id' => 999, 'qty' => '1', 'is_in_stock' => 1], ['qty' => '2', 'is_in_stock' => 1]);

        $this->assertSame([], $this->client->sent);
    }

    public function testDuplicateStockNotificationsInOneRequestAreSentOnce()
    {
        $item = ['product_id' => 10, 'qty' => '3', 'is_in_stock' => 1];
        $original = ['qty' => '5', 'is_in_stock' => 1];

        $observer = $this->stockItemObserver();
        $observer->execute($this->event(['item' => $this->stockItem($item, $original)]));
        $observer->execute($this->event(['item' => $this->stockItem($item, $original)]));
        $this->dispatcher->flush();

        $this->assertSame(['SKU-10'], $this->client->skus());
    }

    public function testApiFailureIsLoggedAndDoesNotBreakTheStockSave()
    {
        $this->client->throw = new \RuntimeException('connection refused');

        $this->saveStock(['product_id' => 10, 'qty' => '3', 'is_in_stock' => 1], ['qty' => '5', 'is_in_stock' => 1]);

        $this->assertNotEmpty($this->logger->byLevel('error'));
    }
}

<?php
namespace Kangaroorewards\Core\Test\Unit\Observer;

use Kangaroorewards\Core\Test\Unit\Support\FakeClient;
use Kangaroorewards\Core\Test\Unit\Support\ProductStateTestCase;

class ProductSaveObserverTest extends ProductStateTestCase
{
    private function save(array $data, $original = null)
    {
        $this->productSaveObserver()->execute($this->event(['product' => $this->product($data, $original)]));
        $this->dispatcher->flush();
    }

    public function testPriceDecreaseSendsAnEventWithTheSku()
    {
        $this->save(['sku' => 'TSHIRT-RED', 'price' => '8.00'], ['price' => '10.00']);

        $this->assertCount(1, $this->client->sent);
        $this->assertSame('TSHIRT-RED', $this->client->sent[0]['sku']);
        $this->assertSame('1', $this->client->sent[0]['storeId']);
        $this->assertSame('https://shop.example.com/', $this->client->sent[0]['domain']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $this->client->sent[0]['occurredAt']);
        $this->assertStringContainsString('Product state change detected', $this->logger->records[0]['message']);
        $this->assertSame(
            \Kangaroorewards\Core\Observer\ProductSaveObserver::class,
            $this->logger->records[0]['context']['source']
        );
        $this->assertStringContainsString('Product state sent', $this->logger->records[2]['message']);
    }

    /**
     * The extension only reports "this SKU changed"; the integration API compares the stored state
     * with the live one and decides whether trigger 34 (price drop) fires. An increase must
     * therefore still be reported, and nothing about the direction of the change is sent.
     */
    public function testPriceIncreaseSendsAnEventWithoutAnyTriggerDecision()
    {
        $this->save(['sku' => 'TSHIRT-RED', 'price' => '12.00'], ['price' => '10.00']);

        $this->assertSame(['TSHIRT-RED'], $this->client->skus());
        $this->assertSame(
            ['domain', 'storeId', 'sku', 'occurredAt'],
            array_keys($this->client->sent[0])
        );
    }

    public function testFirstSynchronizationOfAProductSendsOnlyTheSkuAndLeavesTheBaselineToTheApi()
    {
        // A brand new product: no original data at all.
        $this->save(['sku' => 'NEW-SKU', 'price' => '10.00'], null);

        $this->assertSame(['NEW-SKU'], $this->client->skus());
        $this->assertSame(['domain', 'storeId', 'sku', 'occurredAt'], array_keys($this->client->sent[0]));
    }

    public function testConfigurableParentIsSkippedAndTheVariantSkuIsReported()
    {
        $this->save(['sku' => 'SHIRT', 'type_id' => 'configurable', 'price' => '0.00'], ['price' => '0.00']);
        $this->assertSame([], $this->client->sent);

        $this->save(['sku' => 'SHIRT-RED-M', 'type_id' => 'simple', 'price' => '9.00'], ['price' => '10.00']);
        $this->assertSame(['SHIRT-RED-M'], $this->client->skus());
    }

    public function testGroupedParentIsSkipped()
    {
        $this->save(['sku' => 'BUNDLE-OF-THINGS', 'type_id' => 'grouped'], []);

        $this->assertSame([], $this->client->sent);
    }

    public function testAdminScopeSaveIsReportedForTheDefaultStoreOfEachWebsite()
    {
        $this->save(['sku' => 'SKU-1', 'store_id' => 0, 'website_ids' => [1, 2], 'price' => '5.00'], ['price' => '6.00']);

        $this->assertSame(['1', '2'], array_column($this->client->sent, 'storeId'));
        $this->assertSame(
            ['https://shop.example.com/', 'https://other.example.com/'],
            array_column($this->client->sent, 'domain')
        );
    }

    public function testAdminScopeSaveWithoutWebsitesFallsBackToTheDefaultStoreView()
    {
        $this->save(['sku' => 'SKU-1', 'store_id' => 0, 'price' => '5.00'], ['price' => '6.00']);

        $this->assertSame(['1'], array_column($this->client->sent, 'storeId'));
    }

    public function testNothingIsSentWhenTheStoreIsNotConnectedToKangaroo()
    {
        $this->client->connected = false;

        $this->save(['sku' => 'SKU-1', 'price' => '5.00'], ['price' => '6.00']);

        $this->assertSame([], $this->client->sent);
    }

    public function testProductSaveAndStockSaveOfTheSameChangeProduceASingleRequest()
    {
        $this->lookup->products[10] = ['sku' => 'SKU-1', 'type_id' => 'simple'];

        $this->productSaveObserver()->execute(
            $this->event(['product' => $this->product(['sku' => 'SKU-1', 'price' => '5.00'], ['price' => '6.00'])])
        );
        $this->stockItemObserver()->execute($this->event(['item' => $this->stockItem(
            ['product_id' => 10, 'qty' => '3', 'is_in_stock' => 1],
            ['qty' => '5', 'is_in_stock' => 1]
        )]));
        $this->dispatcher->flush();

        $this->assertSame(['SKU-1'], $this->client->skus());
    }

    public function testApiFailureIsRetriedAndLoggedWithoutBreakingTheSave()
    {
        $this->client->results = [FakeClient::failure(true, 503, 'Service Unavailable')];

        $this->save(['sku' => 'SKU-1', 'price' => '5.00'], ['price' => '6.00']);

        $this->assertCount(2, $this->client->sent);
        $this->assertNotEmpty($this->logger->byLevel('error'));
    }

    public function testExceptionsInsideTheClientNeverReachMagento()
    {
        $this->client->throw = new \RuntimeException('boom');

        $this->save(['sku' => 'SKU-1', 'price' => '5.00'], ['price' => '6.00']);

        $this->assertNotEmpty($this->logger->byLevel('error'));
    }

    public function testMalformedEventIsIgnoredWithoutAnError()
    {
        $this->productSaveObserver()->execute($this->event([]));
        $this->dispatcher->flush();

        $this->assertSame([], $this->client->sent);
    }
}

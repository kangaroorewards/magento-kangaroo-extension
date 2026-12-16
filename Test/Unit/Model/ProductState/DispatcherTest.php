<?php
namespace Kangaroorewards\Core\Test\Unit\Model\ProductState;

use Kangaroorewards\Core\Test\Unit\Support\FakeClient;
use Kangaroorewards\Core\Test\Unit\Support\ProductStateTestCase;

class DispatcherTest extends ProductStateTestCase
{
    private function add($sku = 'SKU-1', array $state = ['price' => '5.00'], $storeId = 1)
    {
        $this->dispatcher->add($storeId, 'https://shop.example.com/', $sku, $state);
    }

    public function testSendsOneRequestPerSkuWithOnlyIdentifiersAndTimestamp()
    {
        $this->dispatcher->time = 1761652800; // 2025-10-28T12:00:00Z
        $this->add('SKU-1');
        $this->dispatcher->flush();

        $this->assertSame([[
            'domain' => 'https://shop.example.com/',
            'storeId' => '1',
            'sku' => 'SKU-1',
            'occurredAt' => '2025-10-28T12:00:00Z',
        ]], $this->client->sent);
        $this->assertStringContainsString('Product state change detected', $this->logger->records[0]['message']);
        $this->assertStringContainsString('Product state sent', $this->logger->records[2]['message']);
        $this->assertSame('SKU-1', $this->logger->records[2]['context']['sku']);
    }

    public function testSameSkuReportedByManyObserversIsMergedIntoOneRequest()
    {
        $this->add('SKU-1', ['price' => '5.00']);
        $this->add('SKU-1', ['qty' => '3']);
        $this->add('SKU-1', ['price' => '5.00']);
        $this->dispatcher->flush();

        $this->assertCount(1, $this->client->sent);
    }

    public function testStockQuantityReportedForTheSkuIsSent()
    {
        $this->add('SKU-1', ['price' => '5.00']);
        $this->add('SKU-1', ['qty' => '3', 'is_in_stock' => '1']);
        $this->dispatcher->flush();

        $this->assertSame('3', $this->client->sent[0]['qty']);
    }

    public function testPriceOnlyChangeSendsNoQuantity()
    {
        $this->add('SKU-1', ['price' => '5.00']);
        $this->dispatcher->flush();

        $this->assertArrayNotHasKey('qty', $this->client->sent[0]);
    }

    public function testDifferentSkusAndStoresAreSentSeparately()
    {
        $this->add('SKU-1');
        $this->add('SKU-2');
        $this->add('SKU-1', ['price' => '5.00'], 2);
        $this->dispatcher->flush();

        $this->assertCount(3, $this->client->sent);
    }

    public function testIdenticalNotificationInsideTheWindowIsSuppressed()
    {
        $this->add('SKU-1');
        $this->dispatcher->flush();

        $this->cache->time += 5;
        $this->add('SKU-1');
        $this->dispatcher->flush();

        $this->assertCount(1, $this->client->sent);
    }

    public function testIdenticalNotificationAfterTheWindowIsSentAgain()
    {
        $this->add('SKU-1');
        $this->dispatcher->flush();

        $this->cache->time += 11;
        $this->add('SKU-1');
        $this->dispatcher->flush();

        $this->assertCount(2, $this->client->sent);
    }

    public function testDifferentStateInsideTheWindowIsNotMistakenForADuplicate()
    {
        $this->add('SKU-1', ['price' => '5.00']);
        $this->dispatcher->flush();

        $this->add('SKU-1', ['price' => '4.00']);
        $this->dispatcher->flush();

        $this->assertCount(2, $this->client->sent);
    }

    public function testInvalidEntriesAreIgnored()
    {
        $this->add('');
        $this->add('SKU-1', [], 0);
        $this->dispatcher->add(1, '', 'SKU-1');
        $this->dispatcher->flush();

        $this->assertSame([], $this->client->sent);
    }

    public function testNothingIsSentWhenNotConnected()
    {
        $this->client->connected = false;
        $this->add();
        $this->dispatcher->flush();

        $this->assertSame([], $this->client->sent);
    }

    public function testRetryableFailureIsRetriedOnceAndLogged()
    {
        $this->client->results = [FakeClient::failure(true, 503, 'Service Unavailable')];
        $this->add('SKU-1');
        $this->dispatcher->flush();

        $this->assertCount(2, $this->client->sent);
        $this->assertCount(1, $this->logger->byLevel('error'));
    }

    public function testNonRetryableFailureIsNotRetriedAndIsLogged()
    {
        $this->client->results = [FakeClient::failure(false, 400, 'Bad request')];
        $this->add();
        $this->dispatcher->flush();

        $this->assertCount(1, $this->client->sent);
        $this->assertCount(1, $this->logger->byLevel('error'));
    }

    public function testRetrySuccessIsLoggedWithoutExposingTheFailureToMagento()
    {
        $this->client->results = [FakeClient::failure(), FakeClient::success()];
        $this->add();

        $this->dispatcher->flush();

        $this->assertCount(2, $this->client->sent);
        $this->assertSame([], $this->logger->byLevel('error'));
    }

    public function testFailedSkuIsNotBlockedByTheDedupWindow()
    {
        $this->client->results = [FakeClient::failure()];
        $this->add('SKU-1');
        $this->dispatcher->flush();

        $this->add('SKU-1');
        $this->dispatcher->flush();

        $this->assertCount(4, $this->client->sent);
    }
}

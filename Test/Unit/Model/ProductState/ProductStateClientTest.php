<?php
namespace Kangaroorewards\Core\Test\Unit\Model\ProductState;

use Kangaroorewards\Core\Helper\KangarooRewardsRequest;
use Kangaroorewards\Core\Model\ProductState\ProductStateClient;
use Kangaroorewards\Core\Test\Unit\Support\RecordingLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductStateClientTest extends TestCase
{
    /** @var KangarooRewardsRequest|\PHPUnit\Framework\MockObject\MockObject */
    private $request;
    /** @var RecordingLogger */
    private $logger;
    /** @var ProductStateClient */
    private $client;

    protected function setUp(): void
    {
        $this->request = $this->getMockBuilder(KangarooRewardsRequest::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['post', 'getLastResult', 'isConnected'])
            ->getMock();
        $this->logger = new RecordingLogger();
        $this->client = new ProductStateClient($this->request, $this->logger);
    }

    private function respond($body, $httpCode = 200, $errno = 0, $error = '')
    {
        $this->request->method('post')->willReturn($body);
        $this->request->method('getLastResult')->willReturn(['http_code' => $httpCode, 'errno' => $errno, 'error' => $error]);
    }

    public function testPostsOnlyIdentifiersToTheProductStateEndpointWithAShortTimeout()
    {
        $this->request->expects($this->once())
            ->method('post')
            ->with(
                'magento/product-state',
                [
                    'domain' => 'https://magento.example.com',
                    'storeId' => '1',
                    'sku' => 'product-sku',
                    'occurredAt' => '2026-10-28T12:00:00Z',
                ],
                ProductStateClient::TIMEOUT_SECONDS
            )
            ->willReturn('{"ok":true}');
        $this->request->method('getLastResult')->willReturn(['http_code' => 200, 'errno' => 0, 'error' => '']);

        $result = $this->client->send('https://magento.example.com', 1, 'product-sku', '2026-10-28T12:00:00Z');

        $this->assertTrue($result['success']);
        $this->assertSame('{"ok":true}', $result['response']);
    }

    public function testOccurredAtIsOptional()
    {
        $this->request->expects($this->once())
            ->method('post')
            ->with('magento/product-state', ['domain' => 'https://m.test', 'storeId' => '2', 'sku' => 'a'])
            ->willReturn('{}');
        $this->request->method('getLastResult')->willReturn(['http_code' => 200, 'errno' => 0, 'error' => '']);

        $this->assertTrue($this->client->send('https://m.test', 2, 'a')['success']);
    }

    public function testStockQuantityIsSentWhenKnown()
    {
        $this->request->expects($this->once())
            ->method('post')
            ->with('magento/product-state', ['domain' => 'https://m.test', 'storeId' => '2', 'sku' => 'a', 'qty' => 7.0])
            ->willReturn('{}');
        $this->request->method('getLastResult')->willReturn(['http_code' => 200, 'errno' => 0, 'error' => '']);

        $this->assertTrue($this->client->send('https://m.test', 2, 'a', null, '7')['success']);
    }

    public function testNetworkErrorIsAFailureThatCanBeRetried()
    {
        $this->respond(false, 0, 28, 'Operation timed out');

        $result = $this->client->send('https://m.test', 1, 'a');

        $this->assertFalse($result['success']);
        $this->assertTrue($result['retryable']);
        $this->assertSame('Operation timed out', $result['error']);
    }

    public function testExceptionIsAFailureThatCanBeRetried()
    {
        $this->request->method('post')->willThrowException(new \RuntimeException('no route'));

        $result = $this->client->send('https://m.test', 1, 'a');

        $this->assertFalse($result['success']);
        $this->assertTrue($result['retryable']);
        $this->assertSame('no route', $result['error']);
    }

    #[DataProvider('statusProvider')]
    #[DataProvider('statusProvider')]
    public function testHttpStatusClassification($status, $success, $retryable)
    {
        $this->respond('{}', $status);

        $result = $this->client->send('https://m.test', 1, 'a');

        $this->assertSame($success, $result['success']);
        $this->assertSame($retryable, $result['retryable']);
    }

    public static function statusProvider()
    {
        return [
            '200' => [200, true, false],
            '204' => [204, true, false],
            '400' => [400, false, false],
            '404' => [404, false, false],
            '422' => [422, false, false],
            '401' => [401, false, true],
            '429' => [429, false, true],
            '500' => [500, false, true],
            '503' => [503, false, true],
        ];
    }

    public function testConnectionCheckFailureCountsAsNotConnected()
    {
        $this->request->method('isConnected')->willThrowException(new \RuntimeException('db down'));

        $this->assertFalse($this->client->isConnected());
        $this->assertNotEmpty($this->logger->byLevel('warning'));
    }

}

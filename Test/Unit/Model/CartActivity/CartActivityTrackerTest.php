<?php
namespace Kangaroorewards\Core\Test\Unit\Model\CartActivity;

use Kangaroorewards\Core\Model\CartActivity\CartActivityClientInterface;
use Kangaroorewards\Core\Model\CartActivity\CartActivityTracker;
use Kangaroorewards\Core\Test\Unit\Support\ArrayCache;
use Kangaroorewards\Core\Test\Unit\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;

class CartActivityTrackerTest extends TestCase
{
    const CREATED_AT = 1795694400; // 2026-11-26T12:00:00Z

    /** @var RecordingCartActivityClient */
    private $client;

    /** @var ArrayCache */
    private $cache;

    /** @var RecordingLogger */
    private $logger;

    /** @var TestableCartActivityTracker */
    private $tracker;

    protected function setUp(): void
    {
        $this->client = new RecordingCartActivityClient();
        $this->cache = new ArrayCache();
        $this->cache->time = self::CREATED_AT;
        $this->logger = new RecordingLogger();
        $this->tracker = new TestableCartActivityTracker($this->client, $this->cache, $this->logger, false);
        $this->tracker->time = self::CREATED_AT;
    }

    public function testTheFirstChangeOfACartIsSentWithTheQuoteCreatedTime()
    {
        $this->tracker->trackChange($this->cart(['A|1' => 1.0]));
        $this->tracker->flush();

        $this->assertSame([[CartActivityClientInterface::PATH_CART_ACTIVITY, [
            'domain' => 'https://shop.example.com/',
            'storeId' => '1',
            'cart_id' => '1042',
            'cart_created_at' => self::CREATED_AT,
            'changed_at' => self::CREATED_AT,
        ]]], $this->client->sent);
    }

    public function testChangesWithoutAnHourLongPauseAreOneActivity()
    {
        $this->changeAt(0, ['A|1' => 1.0]);
        $this->changeAt(600, ['A|1' => 2.0]);
        $this->changeAt(3599 + 600, ['A|1' => 3.0]);

        $this->assertSame([self::CREATED_AT], $this->sentChangeTimes());
    }

    public function testAChangeAfterAnHourLongPauseStartsANewActivity()
    {
        $this->changeAt(0, ['A|1' => 1.0]);
        $this->changeAt(3600, ['A|1' => 2.0]);

        $this->assertSame([self::CREATED_AT, self::CREATED_AT + 3600], $this->sentChangeTimes());
    }

    public function testSavingAQuoteWithoutChangingItsItemsIsNotActivity()
    {
        $this->changeAt(0, ['A|1' => 1.0]);
        $this->changeAt(3600, ['A|1' => 1.0]);

        $this->assertSame([self::CREATED_AT], $this->sentChangeTimes());
    }

    public function testAQuoteFirstSeenEmptyHasHadNoActivity()
    {
        $this->changeAt(0, []);
        $this->changeAt(60, ['A|1' => 1.0]);

        $this->assertSame([self::CREATED_AT + 60], $this->sentChangeTimes());
    }

    public function testEmptyingTheCartIsAChange()
    {
        $this->changeAt(0, ['A|1' => 1.0]);
        $this->changeAt(3600, []);

        $this->assertSame([self::CREATED_AT, self::CREATED_AT + 3600], $this->sentChangeTimes());
    }

    public function testASignedInChangeCarriesTheCustomer()
    {
        $this->tracker->trackChange($this->cart(['A|1' => 1.0], 42, 'shopper@example.com'));
        $this->tracker->flush();

        $this->assertSame(['id' => 42, 'email' => 'shopper@example.com'], $this->client->sent[0][1]['customer']);
    }

    public function testSigningInLinksTheCartOnceWithoutReportingAChange()
    {
        $this->changeAt(0, ['A|1' => 1.0]);
        $this->client->sent = [];

        $this->tracker->trackChange($this->cart(['A|1' => 1.0], 42));
        $this->tracker->trackChange($this->cart(['A|1' => 1.0], 42));
        $this->tracker->flush();

        $this->assertCount(1, $this->client->sent);
        $this->assertArrayNotHasKey('changed_at', $this->client->sent[0][1]);
        $this->assertSame(['id' => 42], $this->client->sent[0][1]['customer']);
    }

    public function testSeveralSavesOfAQuoteInOneRequestSendOneReport()
    {
        $this->tracker->trackChange($this->cart(['A|1' => 1.0]));
        $this->tracker->trackChange($this->cart(['A|1' => 1.0], 42));
        $this->tracker->flush();

        $this->assertCount(1, $this->client->sent);
        $this->assertSame(self::CREATED_AT, $this->client->sent[0][1]['changed_at']);
        $this->assertSame(['id' => 42], $this->client->sent[0][1]['customer']);
    }

    public function testACheckoutIsSentOnceAndAgainWhenTheGuestEntersTheirEmail()
    {
        $cart = $this->cart(['A|1' => 1.0]);
        $this->tracker->trackCheckout($cart);
        $this->tracker->trackCheckout($cart);
        $this->tracker->time += 120;
        $this->tracker->trackCheckout($this->cart(['A|1' => 1.0], null, 'Guest@Example.com'), true);
        $this->tracker->trackCheckout($this->cart(['A|1' => 1.0], null, 'guest@example.com'), true);
        $this->tracker->flush();

        $this->assertCount(1, $this->client->sent);
        $this->assertSame(CartActivityClientInterface::PATH_CHECKOUT_STARTED, $this->client->sent[0][0]);
        $this->assertSame(self::CREATED_AT, $this->client->sent[0][1]['started_at']);
        $this->assertSame(['email' => 'Guest@Example.com'], $this->client->sent[0][1]['customer']);
    }

    public function testAnEmailOnACartWithoutACheckoutReportsNoCheckout()
    {
        $this->tracker->trackCheckout($this->cart(['A|1' => 1.0], null, 'guest@example.com'), true);
        $this->tracker->flush();

        $this->assertSame([], $this->client->sent);
    }

    public function testARetryableFailureIsRetriedOnce()
    {
        $this->client->results = [
            ['success' => false, 'retryable' => true, 'http_code' => 503, 'error' => 'down'],
            ['success' => true, 'retryable' => false, 'http_code' => 202, 'error' => ''],
        ];

        $this->changeAt(0, ['A|1' => 1.0]);

        $this->assertCount(2, $this->client->sent);
        $this->assertSame([], $this->logger->byLevel('error'));
    }

    public function testARejectedReportIsLoggedAndNotRetried()
    {
        $this->client->results = [['success' => false, 'retryable' => false, 'http_code' => 422, 'error' => 'invalid']];

        $this->changeAt(0, ['A|1' => 1.0]);

        $this->assertCount(1, $this->client->sent);
        $this->assertCount(1, $this->logger->byLevel('error'));
    }

    public function testNothingIsSentWhenTheStoreIsNotConnected()
    {
        $this->client->connected = false;

        $this->changeAt(0, ['A|1' => 1.0]);

        $this->assertSame([], $this->client->sent);
    }

    /**
     * @param int $secondsAfterCreation
     * @param array $items
     */
    private function changeAt($secondsAfterCreation, array $items)
    {
        $this->tracker->time = self::CREATED_AT + $secondsAfterCreation;
        $this->cache->time = $this->tracker->time;
        $this->tracker->trackChange($this->cart($items));
        $this->tracker->flush();
    }

    /**
     * @return int[]
     */
    private function sentChangeTimes()
    {
        return array_map(function ($sent) {
            return $sent[1]['changed_at'];
        }, $this->client->sent);
    }

    /**
     * @param array $items
     * @param int|null $customerId
     * @param string|null $email
     * @return array
     */
    private function cart(array $items, $customerId = null, $email = null)
    {
        return [
            'quote_id' => 1042,
            'store_id' => 1,
            'domain' => 'https://shop.example.com/',
            'created_at' => self::CREATED_AT,
            'items' => $items,
            'customer_id' => $customerId,
            'customer_email' => $email,
        ];
    }
}

class TestableCartActivityTracker extends CartActivityTracker
{
    /** @var int */
    public $time = 0;

    protected function now()
    {
        return $this->time;
    }

    protected function releaseClientConnection()
    {
    }
}

class RecordingCartActivityClient implements CartActivityClientInterface
{
    /** @var bool */
    public $connected = true;

    /** @var array */
    public $sent = [];

    /** @var array results returned in order; success once they run out */
    public $results = [];

    public function isConnected()
    {
        return $this->connected;
    }

    public function send($path, array $payload)
    {
        $this->sent[] = [$path, $payload];
        if ($this->results) {
            return array_shift($this->results);
        }

        return ['success' => true, 'retryable' => false, 'http_code' => 202, 'error' => ''];
    }
}

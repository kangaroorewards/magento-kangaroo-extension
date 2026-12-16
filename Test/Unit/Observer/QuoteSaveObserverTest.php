<?php
namespace Kangaroorewards\Core\Test\Unit\Observer;

use Kangaroorewards\Core\Model\CartActivity\CartActivityClientInterface;
use Kangaroorewards\Core\Model\CartActivity\CartActivityTracker;
use Kangaroorewards\Core\Model\CartActivity\QuoteCart;
use Kangaroorewards\Core\Model\ProductState\StoreResolver;
use Kangaroorewards\Core\Observer\QuoteSaveObserver;
use Kangaroorewards\Core\Test\Unit\Support\ArrayCache;
use Kangaroorewards\Core\Test\Unit\Support\FakeStoreManager;
use Kangaroorewards\Core\Test\Unit\Support\RecordingLogger;
use Magento\Framework\App\State;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Event;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\TestCase;

class QuoteSaveObserverTest extends TestCase
{
    /** @var QuoteSaveRecordingClient */
    private $client;

    /** @var QuoteSaveTracker */
    private $tracker;

    protected function setUp(): void
    {
        $this->client = new QuoteSaveRecordingClient();
        $this->tracker = new QuoteSaveTracker($this->client, new ArrayCache(), new RecordingLogger(), false);
    }

    /**
     * Magento creates a guest's cart with its first item without setting is_active; the column default sets it.
     */
    public function testTheFirstItemOfABrandNewCartIsReported()
    {
        $this->save(['is_active' => null]);

        $this->assertCount(1, $this->client->sent);
        $this->assertSame(CartActivityClientInterface::PATH_CART_ACTIVITY, $this->client->sent[0][0]);
        $this->assertSame('1042', $this->client->sent[0][1]['cart_id']);
    }

    public function testAChangeToAnActiveCartIsReported()
    {
        $this->save(['is_active' => '1']);

        $this->assertCount(1, $this->client->sent);
    }

    public function testPlacingAnOrderIsNotACartChange()
    {
        $this->save(['is_active' => '0']);

        $this->assertSame([], $this->client->sent);
    }

    public function testPlacingTheOrderSendsTheGuestEmailOfAStartedCheckout()
    {
        $this->tracker->trackCheckout($this->quoteCart()->fromQuote($this->quote([])));
        $this->tracker->flush();
        $this->client->sent = [];

        $this->save(['is_active' => '0', 'customer_email' => 'guest@example.com']);

        $this->assertCount(1, $this->client->sent);
        $this->assertSame(CartActivityClientInterface::PATH_CHECKOUT_STARTED, $this->client->sent[0][0]);
        $this->assertSame(['email' => 'guest@example.com'], $this->client->sent[0][1]['customer']);
    }

    public function testAnAdminSaveIsNotReported()
    {
        $this->save(['is_active' => '1'], 'adminhtml');

        $this->assertSame([], $this->client->sent);
    }

    /**
     * @param array $quoteData
     * @param string $areaCode
     */
    private function save(array $quoteData, $areaCode = 'frontend')
    {
        $observer = new QuoteSaveObserver($this->tracker, $this->quoteCart(), new State($areaCode), new RecordingLogger());

        $observer->execute(new Observer(['event' => new Event(['quote' => $this->quote($quoteData)])]));
        $this->tracker->flush();
    }

    /**
     * @param array $data
     * @return QuoteSaveFakeQuote
     */
    private function quote(array $data)
    {
        return new QuoteSaveFakeQuote(array_merge([
            'id' => 1042,
            'store_id' => 1,
            'created_at' => '2026-11-26 12:00:00',
            'all_visible_items' => [new DataObject(['sku' => 'MH01', 'product_id' => 10, 'qty' => 1])],
        ], $data));
    }

    /**
     * @return QuoteCart
     */
    private function quoteCart()
    {
        return new QuoteCart(new StoreResolver(new FakeStoreManager()));
    }
}

class QuoteSaveTracker extends CartActivityTracker
{
    protected function releaseClientConnection()
    {
    }
}

class QuoteSaveFakeQuote extends DataObject
{
    public function getId()
    {
        return $this->getData('id');
    }

    public function getAllVisibleItems()
    {
        return $this->getData('all_visible_items');
    }
}

class QuoteSaveRecordingClient implements CartActivityClientInterface
{
    /** @var array */
    public $sent = [];

    public function isConnected()
    {
        return true;
    }

    public function send($path, array $payload)
    {
        $this->sent[] = [$path, $payload];

        return ['success' => true, 'retryable' => false, 'http_code' => 202, 'error' => ''];
    }
}

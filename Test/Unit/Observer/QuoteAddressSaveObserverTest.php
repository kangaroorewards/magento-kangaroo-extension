<?php
namespace Kangaroorewards\Core\Test\Unit\Observer;

use Kangaroorewards\Core\Model\CartActivity\CartActivityClientInterface;
use Kangaroorewards\Core\Model\CartActivity\QuoteCart;
use Kangaroorewards\Core\Model\ProductState\StoreResolver;
use Kangaroorewards\Core\Observer\QuoteAddressSaveObserver;
use Kangaroorewards\Core\Test\Unit\Support\ArrayCache;
use Kangaroorewards\Core\Test\Unit\Support\FakeStoreManager;
use Kangaroorewards\Core\Test\Unit\Support\RecordingLogger;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Event;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\TestCase;

class QuoteAddressSaveObserverTest extends TestCase
{
    /** @var QuoteSaveRecordingClient */
    private $client;

    /** @var QuoteSaveTracker */
    private $tracker;

    /** @var QuoteCart */
    private $quoteCart;

    protected function setUp(): void
    {
        $this->client = new QuoteSaveRecordingClient();
        $this->tracker = new QuoteSaveTracker($this->client, new ArrayCache(), new RecordingLogger(), false);
        $this->quoteCart = new QuoteCart(new StoreResolver(new FakeStoreManager()));
    }

    public function testTheGuestEmailSavedOnTheBillingAddressIsSentForAStartedCheckout()
    {
        $this->startCheckout();

        $this->saveAddress('billing', 'guest@example.com');

        $this->assertCount(1, $this->client->sent);
        $this->assertSame(CartActivityClientInterface::PATH_CHECKOUT_STARTED, $this->client->sent[0][0]);
        $this->assertSame(['email' => 'guest@example.com'], $this->client->sent[0][1]['customer']);
    }

    public function testNothingIsSentWithoutAStartedCheckout()
    {
        $this->saveAddress('billing', 'guest@example.com');

        $this->assertSame([], $this->client->sent);
    }

    public function testAShippingAddressIsIgnored()
    {
        $this->startCheckout();

        $this->saveAddress('shipping', 'guest@example.com');

        $this->assertSame([], $this->client->sent);
    }

    public function testABillingAddressWithoutAnEmailIsIgnored()
    {
        $this->startCheckout();

        $this->saveAddress('billing', '');

        $this->assertSame([], $this->client->sent);
    }

    private function startCheckout()
    {
        $this->tracker->trackCheckout($this->quoteCart->fromQuote($this->quote()));
        $this->tracker->flush();
        $this->client->sent = [];
    }

    /**
     * @param string $type
     * @param string $email
     */
    private function saveAddress($type, $email)
    {
        $address = new DataObject(['address_type' => $type, 'email' => $email, 'quote' => $this->quote()]);
        $observer = new QuoteAddressSaveObserver($this->tracker, $this->quoteCart, new RecordingLogger());

        $observer->execute(new Observer(['event' => new Event(['quote_address' => $address])]));
        $this->tracker->flush();
    }

    /**
     * @return QuoteSaveFakeQuote
     */
    private function quote()
    {
        return new QuoteSaveFakeQuote([
            'id' => 1042,
            'store_id' => 1,
            'is_active' => '1',
            'created_at' => '2026-11-26 12:00:00',
            'all_visible_items' => [new DataObject(['sku' => 'MH01', 'product_id' => 10, 'qty' => 1])],
        ]);
    }
}

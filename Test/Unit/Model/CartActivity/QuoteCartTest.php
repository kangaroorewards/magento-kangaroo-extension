<?php
namespace Kangaroorewards\Core\Test\Unit\Model\CartActivity;

use Kangaroorewards\Core\Model\CartActivity\QuoteCart;
use Kangaroorewards\Core\Model\ProductState\StoreResolver;
use Kangaroorewards\Core\Test\Unit\Support\FakeStoreManager;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;

class QuoteCartTest extends TestCase
{
    /** @var QuoteCart */
    private $quoteCart;

    protected function setUp(): void
    {
        $this->quoteCart = new QuoteCart(new StoreResolver(new FakeStoreManager()));
    }

    public function testAGuestQuoteIsReadWithItsStoreItemsAndUtcCreatedTime()
    {
        $cart = $this->quoteCart->fromQuote($this->quote([
            'customer_id' => null,
            'customer_is_guest' => 1,
            'customer_email' => null,
        ]));

        $this->assertSame([
            'quote_id' => 1042,
            'store_id' => 2,
            'domain' => 'https://other.example.com/',
            'created_at' => 1795694400,
            'items' => ['MH01|10' => 3.0, 'WS03|11' => 1.0],
            'customer_id' => null,
            'customer_email' => null,
        ], $cart);
    }

    public function testASignedInQuoteCarriesTheCustomer()
    {
        $cart = $this->quoteCart->fromQuote($this->quote([
            'customer_id' => 42,
            'customer_is_guest' => 0,
            'customer_email' => ' shopper@example.com ',
        ]));

        $this->assertSame(42, $cart['customer_id']);
        $this->assertSame('shopper@example.com', $cart['customer_email']);
    }

    public function testAGuestEmailStillOnTheBillingAddressIsRead()
    {
        $cart = $this->quoteCart->fromQuote($this->quote([
            'customer_id' => null,
            'customer_email' => null,
            'billing_address' => new DataObject(['email' => ' guest@example.com ']),
        ]));

        $this->assertSame('guest@example.com', $cart['customer_email']);
    }

    public function testAQuoteNotSavedYetIsSkipped()
    {
        $this->assertNull($this->quoteCart->fromQuote($this->quote(['id' => null])));
    }

    /**
     * @param array $data
     * @return DataObject
     */
    private function quote(array $data)
    {
        return new FakeQuote(array_merge([
            'id' => 1042,
            'store_id' => 2,
            'created_at' => '2026-11-26 12:00:00',
            'all_visible_items' => [
                new DataObject(['sku' => 'MH01', 'product_id' => 10, 'qty' => 2]),
                new DataObject(['sku' => 'WS03', 'product_id' => 11, 'qty' => 1]),
                new DataObject(['sku' => 'MH01', 'product_id' => 10, 'qty' => 1]),
            ],
        ], $data));
    }
}

class FakeQuote extends DataObject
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

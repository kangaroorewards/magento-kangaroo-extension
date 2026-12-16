<?php
namespace Kangaroorewards\Core\Test\Unit\Support;

use Kangaroorewards\Core\Observer\MassAttributeUpdateObserver;
use Kangaroorewards\Core\Observer\ProductSaveObserver;
use Kangaroorewards\Core\Observer\StockItemSaveObserver;
use Kangaroorewards\Core\Model\ProductState\StoreResolver;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Event;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\TestCase;

/**
 * Wires the product-state stack against in-memory fakes.
 */
abstract class ProductStateTestCase extends TestCase
{
    /** @var FakeClient */
    protected $client;
    /** @var ArrayCache */
    protected $cache;
    /** @var RecordingLogger */
    protected $logger;
    /** @var FakeStoreManager */
    protected $storeManager;
    /** @var FakeProductLookup */
    protected $lookup;
    /** @var TestableDispatcher */
    protected $dispatcher;

    protected function setUp(): void
    {
        $this->client = new FakeClient();
        $this->cache = new ArrayCache();
        $this->logger = new RecordingLogger();
        $this->storeManager = new FakeStoreManager();
        $this->lookup = new FakeProductLookup();
        $this->dispatcher = new TestableDispatcher($this->client, $this->cache, $this->logger, false);
    }

    protected function productSaveObserver()
    {
        return new ProductSaveObserver($this->dispatcher, new StoreResolver($this->storeManager), $this->logger);
    }

    protected function stockItemObserver()
    {
        return new StockItemSaveObserver(
            $this->dispatcher,
            new StoreResolver($this->storeManager),
            $this->logger,
            $this->lookup
        );
    }

    protected function massUpdateObserver()
    {
        return new MassAttributeUpdateObserver(
            $this->dispatcher,
            new StoreResolver($this->storeManager),
            $this->logger,
            $this->lookup
        );
    }

    /**
     * A product as seen by catalog_product_save_after.
     *
     * @param array $data
     * @param array|null $original Previous values, null for a product that did not exist before
     * @return DataObject
     */
    protected function product(array $data, $original = null)
    {
        $product = new DataObject($data + ['store_id' => 1, 'type_id' => 'simple']);
        $product->setOrigData($original ?: []);

        return $product;
    }

    /**
     * A legacy stock item as seen by cataloginventory_stock_item_save_after.
     *
     * @param array $data
     * @param array $original
     * @return DataObject
     */
    protected function stockItem(array $data, array $original)
    {
        $item = new DataObject($data);
        $item->setOrigData($original);

        return $item;
    }

    protected function event(array $data)
    {
        return new Observer(['event' => new Event($data)]);
    }
}

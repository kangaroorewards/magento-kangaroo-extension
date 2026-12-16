<?php
namespace Kangaroorewards\Core\Test\Unit\Support;

use Magento\Store\Model\StoreManagerInterface;

class FakeStoreManager implements StoreManagerInterface
{
    /** @var int */
    public $currentStoreId = 1;

    /** @var FakeStore[] */
    private $stores = [];

    public function __construct()
    {
        $this->stores[1] = new FakeStore(1, 'https://shop.example.com/');
        $this->stores[2] = new FakeStore(2, 'https://other.example.com/');
    }

    public function getStore($storeId = null)
    {
        return $this->stores[$storeId === null ? $this->currentStoreId : $storeId];
    }

    public function getWebsite($websiteId = null)
    {
        // Website N has store view N as its default view.
        return new FakeWebsite($this->stores[$websiteId]);
    }

    public function getDefaultStoreView()
    {
        return $this->stores[1];
    }
}

<?php
namespace Kangaroorewards\Core\Test\Unit\Support;

use Kangaroorewards\Core\Model\ProductState\ProductLookupInterface;

class FakeProductLookup implements ProductLookupInterface
{
    /** @var array[] product id => ['sku' =>, 'type_id' =>] */
    public $products = [];

    public function findByIds(array $productIds)
    {
        return array_values(array_intersect_key($this->products, array_flip($productIds)));
    }
}

<?php
/**
 * Reads what the cart activity tracker needs from a Magento quote.
 */

namespace Kangaroorewards\Core\Model\CartActivity;

use Kangaroorewards\Core\Model\ProductState\StoreResolver;

class QuoteCart
{
    /**
     * @var StoreResolver
     */
    private $storeResolver;

    /**
     * @param StoreResolver $storeResolver
     */
    public function __construct(StoreResolver $storeResolver)
    {
        $this->storeResolver = $storeResolver;
    }

    /**
     * @param \Magento\Quote\Model\Quote $quote
     * @return array|null quote_id, store_id, domain, created_at (unix seconds), items (quantity by product),
     *                    customer_id (null for a guest), customer_email
     */
    public function fromQuote($quote)
    {
        $quoteId = (int)$quote->getId();
        if ($quoteId <= 0 || (int)$quote->getStoreId() <= 0) {
            return null;
        }

        $stores = $this->storeResolver->resolve((int)$quote->getStoreId());
        if (!$stores) {
            return null;
        }

        $items = [];
        foreach ((array)$quote->getAllVisibleItems() as $item) {
            $key = $item->getSku() . '|' . $item->getProductId();
            $items[$key] = (isset($items[$key]) ? $items[$key] : 0) + (float)$item->getQty();
        }

        // Magento stores quote times in UTC.
        $createdAt = $quote->getCreatedAt() ? strtotime($quote->getCreatedAt() . ' UTC') : false;
        $customerId = (int)$quote->getCustomerId();
        $email = trim((string)$quote->getCustomerEmail());
        // The standard checkout keeps a guest's email on the billing address until the order is placed.
        $billingAddress = $quote->getBillingAddress();
        if ($email === '' && $billingAddress) {
            $email = trim((string)$billingAddress->getEmail());
        }

        return [
            'quote_id' => $quoteId,
            'store_id' => $stores[0]['store_id'],
            'domain' => $stores[0]['domain'],
            'created_at' => $createdAt !== false ? $createdAt : null,
            'items' => $items,
            'customer_id' => $customerId > 0 && !$quote->getCustomerIsGuest() ? $customerId : null,
            'customer_email' => $email !== '' ? $email : null,
        ];
    }
}

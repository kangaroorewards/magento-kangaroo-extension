<?php
/**
 * A guest who signs in to an account that already has a cart: Magento moves the guest quote's items into the
 * customer's quote. The guest quote is linked to the customer, so the activity they had on it as a guest counts for
 * them; the change of the customer's quote is reported when it is saved.
 */

namespace Kangaroorewards\Core\Observer;

use Kangaroorewards\Core\Model\CartActivity\CartActivityTracker;
use Kangaroorewards\Core\Model\CartActivity\QuoteCart;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

class QuoteMergeObserver implements ObserverInterface
{
    /**
     * @var CartActivityTracker
     */
    private $tracker;

    /**
     * @var QuoteCart
     */
    private $quoteCart;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param CartActivityTracker $tracker
     * @param QuoteCart $quoteCart
     * @param LoggerInterface $logger
     */
    public function __construct(CartActivityTracker $tracker, QuoteCart $quoteCart, LoggerInterface $logger)
    {
        $this->tracker = $tracker;
        $this->quoteCart = $quoteCart;
        $this->logger = $logger;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        try {
            $customerQuote = $observer->getEvent()->getQuote();
            $guestQuote = $observer->getEvent()->getSource();
            if (!$customerQuote || !$guestQuote || !$this->tracker->isEnabled()) {
                return;
            }

            $customerCart = $this->quoteCart->fromQuote($customerQuote);
            $guestCart = $this->quoteCart->fromQuote($guestQuote);
            if ($customerCart === null || $guestCart === null || $customerCart['customer_id'] === null
                || $guestCart['quote_id'] === $customerCart['quote_id']) {
                return;
            }

            $guestCart['customer_id'] = $customerCart['customer_id'];
            $guestCart['customer_email'] = $customerCart['customer_email'];
            $this->tracker->linkCustomer($guestCart);
        } catch (\Throwable $exception) {
            $this->logger->error('[Kangaroo Rewards] Cart merge observer failed', ['error' => $exception->getMessage()]);
        }
    }
}

<?php
/**
 * The payment step of the standard checkout saves a guest's email on the billing address without saving the quote
 * itself, so the quote save observer never sees it. Reports it here so a started checkout of a guest who leaves before
 * ordering can still be linked to the customer.
 */

namespace Kangaroorewards\Core\Observer;

use Kangaroorewards\Core\Model\CartActivity\CartActivityTracker;
use Kangaroorewards\Core\Model\CartActivity\QuoteCart;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

class QuoteAddressSaveObserver implements ObserverInterface
{
    const BILLING_ADDRESS_TYPE = 'billing';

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
            $address = $observer->getEvent()->getQuoteAddress();
            if (!$address || $address->getAddressType() !== self::BILLING_ADDRESS_TYPE) {
                return;
            }

            $email = trim((string)$address->getEmail());
            $quote = $address->getQuote();
            if ($email === '' || !$quote || !$this->tracker->isEnabled()) {
                return;
            }

            $cart = $this->quoteCart->fromQuote($quote);
            if ($cart === null || $cart['customer_id'] !== null) {
                return;
            }

            if ($cart['customer_email'] === null) {
                $cart['customer_email'] = $email;
            }
            $this->tracker->trackCheckout($cart, true);
        } catch (\Throwable $exception) {
            $this->logger->error('[Kangaroo Rewards] Quote address observer failed', ['error' => $exception->getMessage()]);
        }
    }
}

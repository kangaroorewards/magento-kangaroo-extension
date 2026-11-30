<?php
/**
 * Reports a checkout when the shopper opens the checkout page, for guests too (the storefront script can only report
 * signed-in shoppers). A guest's email entered later is reported by QuoteSaveObserver.
 */

namespace Kangaroorewards\Core\Observer;

use Kangaroorewards\Core\Model\CartActivity\CartActivityTracker;
use Kangaroorewards\Core\Model\CartActivity\QuoteCart;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

class CheckoutStartedObserver implements ObserverInterface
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
     * @var CheckoutSession
     */
    private $checkoutSession;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param CartActivityTracker $tracker
     * @param QuoteCart $quoteCart
     * @param CheckoutSession $checkoutSession
     * @param LoggerInterface $logger
     */
    public function __construct(
        CartActivityTracker $tracker,
        QuoteCart $quoteCart,
        CheckoutSession $checkoutSession,
        LoggerInterface $logger
    ) {
        $this->tracker = $tracker;
        $this->quoteCart = $quoteCart;
        $this->checkoutSession = $checkoutSession;
        $this->logger = $logger;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        try {
            if (!$this->tracker->isEnabled()) {
                return;
            }

            $quote = $this->checkoutSession->getQuote();
            if (!$quote->getId() || !$quote->getItemsCount()) {
                return;
            }

            $cart = $this->quoteCart->fromQuote($quote);
            if ($cart !== null) {
                $this->tracker->trackCheckout($cart);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('[Kangaroo Rewards] Checkout started observer failed', ['error' => $exception->getMessage()]);
        }
    }
}

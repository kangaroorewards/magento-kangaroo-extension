<?php
/**
 * Reports cart changes, sign-ins (a quote that gets its customer) and a guest's email on a started checkout, whatever
 * saved the quote on the storefront: cart page, mini-cart, REST or GraphQL carts. Admin and cron saves are not
 * shopper activity. Errors are swallowed so a Kangaroo problem can never break a cart.
 */

namespace Kangaroorewards\Core\Observer;

use Kangaroorewards\Core\Model\CartActivity\CartActivityTracker;
use Kangaroorewards\Core\Model\CartActivity\QuoteCart;
use Magento\Framework\App\State;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

class QuoteSaveObserver implements ObserverInterface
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
     * @var State
     */
    private $appState;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param CartActivityTracker $tracker
     * @param QuoteCart $quoteCart
     * @param State $appState
     * @param LoggerInterface $logger
     */
    public function __construct(CartActivityTracker $tracker, QuoteCart $quoteCart, State $appState, LoggerInterface $logger)
    {
        $this->tracker = $tracker;
        $this->quoteCart = $quoteCart;
        $this->appState = $appState;
        $this->logger = $logger;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        try {
            $quote = $observer->getEvent()->getQuote();
            if (!$quote || $this->isBackOffice() || !$this->tracker->isEnabled()) {
                return;
            }

            $cart = $this->quoteCart->fromQuote($quote);
            if ($cart === null) {
                return;
            }

            // Placing the order is not a cart change, but it is when a guest's email first reaches the quote, so
            // the started checkout can still be linked to the customer.
            if (!$this->isOrdered($quote)) {
                $this->tracker->trackChange($cart);
            }
            $this->tracker->trackCheckout($cart, true);
        } catch (\Throwable $exception) {
            $this->logger->error('[Kangaroo Rewards] Cart activity observer failed', ['error' => $exception->getMessage()]);
        }
    }

    /**
     * A brand-new quote has no is_active value yet (the column default sets it on insert), so only an explicit
     * "not active" means the quote became an order.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @return bool
     */
    private function isOrdered($quote)
    {
        $isActive = $quote->getIsActive();

        return $isActive !== null && !$isActive;
    }

    /**
     * @return bool
     */
    private function isBackOffice()
    {
        try {
            return in_array($this->appState->getAreaCode(), ['adminhtml', 'crontab'], true);
        } catch (\Exception $exception) {
            // No area: a command-line script, not a shopper.
            return true;
        }
    }
}

<?php
/**
 * Sends cart activity and checkouts to the integration API.
 */

namespace Kangaroorewards\Core\Model\CartActivity;

interface CartActivityClientInterface
{
    const PATH_CART_ACTIVITY = 'magento/cart-activity';
    const PATH_CHECKOUT_STARTED = 'magento/checkout-started';

    /**
     * Whether this installation has saved Kangaroo credentials.
     *
     * @return bool
     */
    public function isConnected();

    /**
     * @param string $path
     * @param array $payload
     * @return array{success: bool, retryable: bool, http_code: int, error: string}
     */
    public function send($path, array $payload);
}

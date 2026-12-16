<?php
/**
 * Reports a quote's (cart's) activity and checkout to the integration API, for guests and signed-in shoppers.
 *
 * - Cart activity is grouped like the API does: every change until the cart has been left alone for an hour is one
 *   activity, and only the first change of each activity is sent, so a shopper's clicks never flood the API.
 * - A quote that gets a customer (sign-in) is linked to them once; the API links the cart's earlier guest activity.
 * - A checkout is sent once, and once more when a guest has entered their email, so the API can link it.
 * - The state of each quote is kept in the Magento cache for a week. Requests are sent when the PHP request ends,
 *   after the response has been released to the shopper; failures are logged and never reach Magento.
 */

namespace Kangaroorewards\Core\Model\CartActivity;

use Magento\Framework\App\CacheInterface;
use Psr\Log\LoggerInterface;

class CartActivityTracker
{
    const QUIET_PERIOD_SECONDS = 3600;

    const STATE_LIFETIME_SECONDS = 604800;

    /** Total delivery attempts for retryable failures (first send included). */
    const MAX_ATTEMPTS = 2;

    const CACHE_PREFIX = 'kangaroo_cart_activity_';

    /**
     * @var CartActivityClientInterface
     */
    private $client;

    /**
     * @var CacheInterface
     */
    private $cache;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var bool
     */
    private $deferToShutdown;

    /**
     * @var bool|null
     */
    private $enabled = null;

    /**
     * Keyed by path + quote id, so several saves of a quote in one request send one request.
     *
     * @var array
     */
    private $pending = [];

    /**
     * @var bool
     */
    private $shutdownRegistered = false;

    /**
     * @param CartActivityClientInterface $client
     * @param CacheInterface $cache
     * @param LoggerInterface $logger
     * @param bool $deferToShutdown Flush automatically when the PHP process ends
     */
    public function __construct(
        CartActivityClientInterface $client,
        CacheInterface $cache,
        LoggerInterface $logger,
        $deferToShutdown = true
    ) {
        $this->client = $client;
        $this->cache = $cache;
        $this->logger = $logger;
        $this->deferToShutdown = (bool)$deferToShutdown;
    }

    /**
     * @return bool
     */
    public function isEnabled()
    {
        if ($this->enabled === null) {
            try {
                $this->enabled = (bool)$this->client->isConnected();
            } catch (\Throwable $exception) {
                $this->logger->warning('[Kangaroo Rewards] Cart activity: connection check failed', [
                    'error' => $exception->getMessage(),
                ]);
                $this->enabled = false;
            }
        }

        return $this->enabled;
    }

    /**
     * A quote was saved: reports the first change of an activity, and links a quote that has a customer.
     *
     * @param array $cart see QuoteCart::fromQuote()
     * @return void
     */
    public function trackChange(array $cart)
    {
        $state = $this->loadState($cart['quote_id']);
        $signature = $this->signature($cart['items']);
        if ($state !== null && isset($state['signature']) && $state['signature'] === $signature) {
            $this->linkCustomer($cart);

            return;
        }

        $now = $this->now();
        $lastChangedAt = $state !== null && isset($state['last_changed_at']) ? (int)$state['last_changed_at'] : 0;
        $state = (array)$state;
        $state['signature'] = $signature;
        // A quote first seen empty (created without items) has had no activity yet.
        if ($lastChangedAt === 0 && $cart['items'] === []) {
            $this->saveState($cart['quote_id'], $state);

            return;
        }

        $state['last_changed_at'] = $now;
        $isNewActivity = $lastChangedAt === 0 || $now - $lastChangedAt >= self::QUIET_PERIOD_SECONDS;
        if ($isNewActivity && $cart['customer_id'] !== null) {
            $state['linked_customer_id'] = $cart['customer_id'];
        }
        $this->saveState($cart['quote_id'], $state);

        if ($isNewActivity) {
            $this->queue(CartActivityClientInterface::PATH_CART_ACTIVITY, $cart, [
                'cart_created_at' => $cart['created_at'],
                'changed_at' => $now,
            ]);

            return;
        }

        $this->linkCustomer($cart);
    }

    /**
     * Links the quote to its customer once (a sign-in), without reporting a change.
     *
     * @param array $cart
     * @return void
     */
    public function linkCustomer(array $cart)
    {
        if ($cart['customer_id'] === null) {
            return;
        }

        $state = (array)$this->loadState($cart['quote_id']);
        if (isset($state['linked_customer_id']) && (int)$state['linked_customer_id'] === (int)$cart['customer_id']) {
            return;
        }
        $state['linked_customer_id'] = $cart['customer_id'];
        $this->saveState($cart['quote_id'], $state);

        $this->queue(CartActivityClientInterface::PATH_CART_ACTIVITY, $cart, []);
    }

    /**
     * Reports the checkout of the quote once per shopper identity: a guest who enters their email is reported again.
     *
     * @param array $cart
     * @param bool $onlyIfStarted true when the quote is only being saved, to report a guest's email on a started checkout
     * @return void
     */
    public function trackCheckout(array $cart, $onlyIfStarted = false)
    {
        $state = (array)$this->loadState($cart['quote_id']);
        $hasStarted = isset($state['checkout_started_at']);
        if ($onlyIfStarted && !$hasStarted) {
            return;
        }

        $identity = $this->identity($cart);
        if ($hasStarted && isset($state['checkout_identity']) && $state['checkout_identity'] === $identity) {
            return;
        }

        $startedAt = $hasStarted ? (int)$state['checkout_started_at'] : $this->now();
        $state['checkout_started_at'] = $startedAt;
        $state['checkout_identity'] = $identity;
        $this->saveState($cart['quote_id'], $state);

        $this->queue(CartActivityClientInterface::PATH_CHECKOUT_STARTED, $cart, ['started_at' => $startedAt]);
    }

    /**
     * Deliver everything collected so far.
     *
     * @return void
     */
    public function flush()
    {
        if (!$this->pending) {
            return;
        }

        $entries = array_values($this->pending);
        $this->pending = [];
        if (!$this->isEnabled()) {
            return;
        }

        $this->releaseClientConnection();
        foreach ($entries as $entry) {
            try {
                $this->deliver($entry['path'], $entry['payload']);
            } catch (\Throwable $exception) {
                $this->logger->error('[Kangaroo Rewards] Cart activity dispatch failed', [
                    'path' => $entry['path'],
                    'cart_id' => $entry['payload']['cart_id'],
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }

    /**
     * @return int
     */
    protected function now()
    {
        return time();
    }

    /**
     * Send the response to the browser first (PHP-FPM) so the shopper never waits for the API.
     *
     * @return void
     */
    protected function releaseClientConnection()
    {
        if ($this->deferToShutdown && PHP_SAPI !== 'cli' && function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
    }

    /**
     * @param string $path
     * @param array $cart
     * @param array $fields
     * @return void
     */
    private function queue($path, array $cart, array $fields)
    {
        $payload = [
            'domain' => (string)$cart['domain'],
            'storeId' => (string)$cart['store_id'],
            'cart_id' => (string)$cart['quote_id'],
        ];
        $customer = array_filter([
            'id' => $cart['customer_id'],
            'email' => $cart['customer_email'],
        ], function ($value) {
            return $value !== null && $value !== '';
        });
        if ($customer) {
            $payload['customer'] = $customer;
        }

        $key = $path . '|' . $cart['quote_id'];
        // A reported change in this request also links the cart, so a later link-only report adds nothing.
        $previous = isset($this->pending[$key]) ? $this->pending[$key]['payload'] : [];
        $this->pending[$key] = ['path' => $path, 'payload' => array_merge($previous, $payload, $fields)];
        $this->scheduleFlush();
    }

    /**
     * @param string $path
     * @param array $payload
     * @return void
     */
    private function deliver($path, array $payload)
    {
        $attempts = 1;
        $result = $this->client->send($path, $payload);
        if (!$result['success'] && $result['retryable'] && $attempts < self::MAX_ATTEMPTS) {
            $attempts++;
            $result = $this->client->send($path, $payload);
        }

        if ($result['success']) {
            $this->logger->info('[Kangaroo Rewards] Cart activity sent', [
                'path' => $path,
                'cart_id' => $payload['cart_id'],
                'attempts' => $attempts,
            ]);

            return;
        }

        $this->logger->error('[Kangaroo Rewards] Cart activity delivery failed', [
            'path' => $path,
            'cart_id' => $payload['cart_id'],
            'http_code' => $result['http_code'],
            'attempts' => $attempts,
            'error' => $result['error'],
        ]);
    }

    /**
     * @return void
     */
    private function scheduleFlush()
    {
        if ($this->deferToShutdown && !$this->shutdownRegistered) {
            $this->shutdownRegistered = true;
            register_shutdown_function([$this, 'flush']);
        }
    }

    /**
     * @param array $items quantity by item key
     * @return string
     */
    private function signature(array $items)
    {
        ksort($items);

        return sha1(json_encode($items));
    }

    /**
     * @param array $cart
     * @return string
     */
    private function identity(array $cart)
    {
        if ($cart['customer_id'] !== null) {
            return 'customer:' . $cart['customer_id'];
        }

        return $cart['customer_email'] !== null && $cart['customer_email'] !== '' ? 'email:' . strtolower($cart['customer_email']) : '';
    }

    /**
     * @param int|string $quoteId
     * @return array|null
     */
    private function loadState($quoteId)
    {
        $cached = $this->cache->load(self::CACHE_PREFIX . $quoteId);
        if ($cached === false || $cached === null) {
            return null;
        }
        $state = json_decode((string)$cached, true);

        return is_array($state) ? $state : null;
    }

    /**
     * @param int|string $quoteId
     * @param array $state
     * @return void
     */
    private function saveState($quoteId, array $state)
    {
        $this->cache->save(json_encode($state), self::CACHE_PREFIX . $quoteId, [], self::STATE_LIFETIME_SECONDS);
    }
}

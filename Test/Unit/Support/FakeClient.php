<?php
namespace Kangaroorewards\Core\Test\Unit\Support;

use Kangaroorewards\Core\Model\ProductState\ProductStateClientInterface;

/**
 * Records the events the module would send, with programmable outcomes.
 */
class FakeClient implements ProductStateClientInterface
{
    /** @var array[] */
    public $sent = [];

    /** @var bool */
    public $connected = true;

    /** @var array[] Results returned in order; the last one repeats. Default is success. */
    public $results = [];

    /** @var \Throwable|null */
    public $throw = null;

    public function isConnected()
    {
        return $this->connected;
    }

    public function send($domain, $storeId, $sku, $occurredAt = null, $qty = null)
    {
        $event = ['domain' => $domain, 'storeId' => (string)$storeId, 'sku' => $sku, 'occurredAt' => $occurredAt];
        if ($qty !== null) {
            $event['qty'] = $qty;
        }
        $this->sent[] = $event;
        if ($this->throw) {
            throw $this->throw;
        }
        if (count($this->results) > 1) {
            return array_shift($this->results);
        }

        return $this->results ? $this->results[0] : self::success();
    }

    public function skus()
    {
        return array_column($this->sent, 'sku');
    }

    public static function success()
    {
        return ['success' => true, 'retryable' => false, 'http_code' => 200, 'response' => '{}', 'error' => ''];
    }

    public static function failure($retryable = true, $httpCode = 503, $error = 'Service Unavailable')
    {
        return ['success' => false, 'retryable' => $retryable, 'http_code' => $httpCode, 'response' => null, 'error' => $error];
    }
}

<?php
/**
 * Posts cart activity and checkouts to the integration API with the store's Kangaroo credentials.
 */

namespace Kangaroorewards\Core\Model\CartActivity;

use Kangaroorewards\Core\Helper\KangarooRewardsRequest;

class CartActivityClient implements CartActivityClientInterface
{
    const TIMEOUT_SECONDS = 5;

    /**
     * @var KangarooRewardsRequest
     */
    private $request;

    /**
     * @param KangarooRewardsRequest $request
     */
    public function __construct(KangarooRewardsRequest $request)
    {
        $this->request = $request;
    }

    /**
     * @inheritdoc
     */
    public function isConnected()
    {
        return (bool)$this->request->isConnected();
    }

    /**
     * @inheritdoc
     */
    public function send($path, array $payload)
    {
        try {
            $response = $this->request->post($path, $payload, self::TIMEOUT_SECONDS);
        } catch (\Throwable $exception) {
            return $this->result(false, true, 0, $exception->getMessage());
        }

        $last = $this->request->getLastResult();
        $httpCode = (int)$last['http_code'];
        if ((int)$last['errno'] !== 0 || $response === false) {
            return $this->result(false, true, $httpCode, $last['error'] !== '' ? $last['error'] : 'Request to the Kangaroo API failed');
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            $retryable = $httpCode >= 500 || in_array($httpCode, [401, 408, 429], true);

            return $this->result(false, $retryable, $httpCode, 'Kangaroo API responded with HTTP ' . $httpCode);
        }

        return $this->result(true, false, $httpCode, '');
    }

    /**
     * @param bool $success
     * @param bool $retryable
     * @param int $httpCode
     * @param string $error
     * @return array
     */
    private function result($success, $retryable, $httpCode, $error)
    {
        return ['success' => $success, 'retryable' => $retryable, 'http_code' => $httpCode, 'error' => $error];
    }
}

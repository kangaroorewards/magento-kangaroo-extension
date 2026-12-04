<?php
namespace Kangaroorewards\Core\Test\Unit\Support;

use Magento\Framework\App\CacheInterface;

/**
 * Cache whose entries expire according to a controllable clock.
 */
class ArrayCache implements CacheInterface
{
    /** @var int */
    public $time = 1000;

    private $entries = [];

    public function getFrontend()
    {
        return null;
    }

    public function load($identifier)
    {
        if (!isset($this->entries[$identifier]) || $this->entries[$identifier]['expires'] <= $this->time) {
            return false;
        }

        return $this->entries[$identifier]['data'];
    }

    public function save($data, $identifier, $tags = [], $lifeTime = null)
    {
        $this->entries[$identifier] = ['data' => $data, 'expires' => $this->time + (int)$lifeTime];

        return true;
    }

    public function remove($identifier)
    {
        unset($this->entries[$identifier]);

        return true;
    }

    public function clean($tags = [])
    {
        $this->entries = [];

        return true;
    }
}

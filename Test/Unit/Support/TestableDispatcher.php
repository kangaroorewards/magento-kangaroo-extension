<?php
namespace Kangaroorewards\Core\Test\Unit\Support;

use Kangaroorewards\Core\Model\ProductState\Dispatcher;

/**
 * Dispatcher with a controllable clock.
 */
class TestableDispatcher extends Dispatcher
{
    /** @var int */
    public $time = 1000;

    protected function now()
    {
        return $this->time;
    }
}

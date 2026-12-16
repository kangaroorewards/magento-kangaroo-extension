<?php
namespace Kangaroorewards\Core\Test\Unit\Support;

class FakeWebsite
{
    private $defaultStore;

    public function __construct($defaultStore)
    {
        $this->defaultStore = $defaultStore;
    }

    public function getDefaultStore()
    {
        return $this->defaultStore;
    }
}

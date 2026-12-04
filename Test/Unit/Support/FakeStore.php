<?php
namespace Kangaroorewards\Core\Test\Unit\Support;

class FakeStore
{
    private $id;
    private $baseUrl;

    public function __construct($id, $baseUrl)
    {
        $this->id = $id;
        $this->baseUrl = $baseUrl;
    }

    public function getId()
    {
        return $this->id;
    }

    public function getBaseUrl()
    {
        return $this->baseUrl;
    }
}

<?php
namespace Kangaroorewards\Core\Test\Unit\Support;

use Psr\Log\AbstractLogger;

class RecordingLogger extends AbstractLogger
{
    /** @var array[] */
    public $records = [];

    public function log($level, $message, array $context = []): void
    {
        $this->records[] = ['level' => (string)$level, 'message' => (string)$message, 'context' => $context];
    }

    /**
     * @param string $level
     * @return array[]
     */
    public function byLevel($level)
    {
        return array_values(array_filter($this->records, function ($record) use ($level) {
            return $record['level'] === $level;
        }));
    }
}

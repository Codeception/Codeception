<?php

declare(strict_types=1);

namespace Codeception\Event;

use Codeception\TestInterface;

class FailEvent extends TestEvent
{
    public function __construct(TestInterface $test, private readonly \Throwable $fail, ?float $time = 0.0)
    {
        parent::__construct($test, $time);
    }

    public function getFail(): \Throwable
    {
        return $this->fail;
    }
}

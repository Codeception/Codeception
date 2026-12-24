<?php

declare(strict_types=1);

namespace Codeception\Event;

use Codeception\TestInterface;

class TestEvent extends \Symfony\Contracts\EventDispatcher\Event
{
    public function __construct(private readonly TestInterface $test, private readonly ?float $time = 0.0)
    {
    }

    public function getTest(): TestInterface
    {
        return $this->test;
    }

    public function getTime(): float
    {
        return $this->time ?? 0.0;
    }
}

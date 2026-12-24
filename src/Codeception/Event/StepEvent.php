<?php

declare(strict_types=1);

namespace Codeception\Event;

use Codeception\Step;
use Codeception\TestInterface;

class StepEvent extends \Symfony\Contracts\EventDispatcher\Event
{
    public function __construct(private readonly TestInterface $test, private readonly Step $step)
    {
    }

    public function getTest(): TestInterface
    {
        return $this->test;
    }

    public function getStep(): Step
    {
        return $this->step;
    }
}

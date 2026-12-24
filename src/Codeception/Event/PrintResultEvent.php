<?php

declare(strict_types=1);

namespace Codeception\Event;

use Codeception\ResultAggregator;

class PrintResultEvent extends \Symfony\Contracts\EventDispatcher\Event
{
    public function __construct(private readonly ResultAggregator $result)
    {
    }

    public function getResult(): ResultAggregator
    {
        return $this->result;
    }
}

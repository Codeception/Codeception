<?php

declare(strict_types=1);

namespace Codeception\Event;

use Codeception\ResultAggregator;
use Codeception\Suite;

class SuiteEvent extends \Symfony\Contracts\EventDispatcher\Event
{
    public function __construct(
        private readonly ?Suite $suite = null,
        private readonly array $settings = [],
        private readonly ?ResultAggregator $result = null,
    ) {
    }

    public function getSuite(): Suite
    {
        return $this->suite ?? throw new \LogicException('This event is not about a suite');
    }

    public function getSettings(): array
    {
        return $this->settings;
    }

    public function getResult(): ?ResultAggregator
    {
        return $this->result;
    }
}

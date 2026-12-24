<?php

declare(strict_types=1);

namespace Tests\Support\Double;

use Codeception\Actor;
use Codeception\Lib\Actor\Shared\Friend;
use Codeception\Lib\Actor\Shared\Retry;

class Shopper extends Actor
{
    use Friend;
    use Retry;

    /** @return int[] */
    public function patience(): array
    {
        return [$this->retryNum, $this->retryInterval];
    }
}

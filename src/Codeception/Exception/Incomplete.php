<?php

declare(strict_types=1);

namespace Codeception\Exception;

if (interface_exists(\PHPUnit\Framework\IncompleteTest::class)) {
    class Incomplete extends Failure implements \PHPUnit\Framework\IncompleteTest
    {
    }
} else {
    class Incomplete extends Failure
    {
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Exception;

if (interface_exists(\PHPUnit\Framework\SkippedTest::class)) {
    class Skipped extends Failure implements \PHPUnit\Framework\SkippedTest
    {
    }
} else {
    class Skipped extends Failure
    {
    }
}

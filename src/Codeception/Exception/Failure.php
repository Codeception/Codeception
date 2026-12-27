<?php

declare(strict_types=1);

namespace Codeception\Exception;

if (class_exists(\PHPUnit\Framework\AssertionFailedError::class)) {
    class Failure extends \PHPUnit\Framework\AssertionFailedError
    {
    }
} else {
    class Failure extends \RuntimeException
    {
    }
}

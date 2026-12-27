<?php

declare(strict_types=1);

namespace Codeception\Test\Interfaces;

if (interface_exists(\PHPUnit\Framework\Test::class)) {
    interface KnownToPhpUnit extends \PHPUnit\Framework\Test, \PHPUnit\Framework\SelfDescribing
    {
    }
} else {
    interface KnownToPhpUnit
    {
    }
}

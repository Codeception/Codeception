<?php

declare(strict_types=1);

namespace Codeception\Exception;

class TestParseException extends \Exception
{
    public function __construct(string $file, string $reason, int $line = 0)
    {
        parent::__construct("Couldn't parse test '$file'" . ($line ? " on line $line" : '') . "\n$reason");
    }
}

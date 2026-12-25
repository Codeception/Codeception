<?php

declare(strict_types=1);

namespace Codeception\Exception;

class TestParseException extends \Exception
{
    public function __construct(string $fileName, ?string $errors = null, ?int $line = null, ?\Throwable $previous = null)
    {
        parent::__construct("Couldn't parse test '$fileName'" . ($line ? " on line $line" : '') . "\n$errors", previous: $previous);
    }
}

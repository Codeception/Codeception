<?php

declare(strict_types=1);

namespace Codeception\Exception;

class Error extends \ErrorException
{
    public function __construct(string $message, int $severity, string $file, int $line)
    {
        parent::__construct("$message at $file:$line", $severity, $severity, $file, $line);
    }
}

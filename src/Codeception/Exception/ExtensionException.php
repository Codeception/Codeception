<?php

declare(strict_types=1);

namespace Codeception\Exception;

class ExtensionException extends \Exception
{
    public function __construct(object|string $extension, string $message, ?\Throwable $previous = null)
    {
        parent::__construct((is_object($extension) ? $extension::class : $extension) . "\n\n$message", previous: $previous);
    }
}

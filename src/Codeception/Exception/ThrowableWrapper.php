<?php

declare(strict_types=1);

namespace Codeception\Exception;

class ThrowableWrapper extends \Exception
{
    public function __construct(\Throwable $throwable)
    {
        parent::__construct($throwable::class . ": {$throwable->getMessage()}", (int) $throwable->getCode(), $throwable);
        $this->file = $throwable->getFile();
        $this->line = $throwable->getLine();
    }
}

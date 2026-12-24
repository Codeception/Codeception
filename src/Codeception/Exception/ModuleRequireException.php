<?php

declare(strict_types=1);

namespace Codeception\Exception;

class ModuleRequireException extends \Exception
{
    public function __construct(object|string $module, string $message)
    {
        parent::__construct('[' . (is_object($module) ? $module::class : $module) . "] module requirements not met --\n \n$message");
    }
}

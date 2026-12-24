<?php

declare(strict_types=1);

namespace Codeception\Exception;

class ModuleConfigException extends \Exception
{
    public function __construct(object|string $module, string $message, ?\Throwable $previous = null)
    {
        $name = preg_replace('~^\\\\?Codeception\\\\Module\\\\~', '', is_object($module) ? $module::class : $module);
        parent::__construct("$name module is not configured!\n \n$message", 0, $previous);
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Exception;

class ModuleException extends \Exception
{
    protected string $module;

    public function __construct(object|string $module, string $message)
    {
        $this->module = ltrim(is_object($module) ? $module::class : $module, '\\');
        parent::__construct(preg_replace('~^Codeception\\\\Module\\\\~', '', $this->module) . ": $message");
    }
}

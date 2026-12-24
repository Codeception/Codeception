<?php

declare(strict_types=1);

namespace Codeception\Lib\Interfaces;

interface DependsOnModule
{
    /**
     * Map of required class or interface => message explaining how to configure it.
     * The matching module is handed over to `_inject()`.
     *
     * @return array<class-string, string>
     */
    public function _depends(): array;
}

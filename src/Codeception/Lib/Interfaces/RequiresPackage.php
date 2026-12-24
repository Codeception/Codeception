<?php

declare(strict_types=1);

namespace Codeception\Lib\Interfaces;

interface RequiresPackage
{
    /** @return array<class-string, string> map of required class => Composer package providing it */
    public function _requires(): array;
}

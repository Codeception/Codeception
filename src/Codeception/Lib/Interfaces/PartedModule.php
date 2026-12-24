<?php

declare(strict_types=1);

namespace Codeception\Lib\Interfaces;

interface PartedModule
{
    /** @return string[] names of the parts, matched against `@part` annotations of the actions */
    public function _parts(): array;
}

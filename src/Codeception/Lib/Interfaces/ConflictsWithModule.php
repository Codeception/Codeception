<?php

declare(strict_types=1);

namespace Codeception\Lib\Interfaces;

interface ConflictsWithModule
{
    /** Class or interface name of the module that can't be enabled alongside this one. */
    public function _conflicts(): string;
}

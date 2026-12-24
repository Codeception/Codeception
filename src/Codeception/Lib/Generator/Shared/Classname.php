<?php

declare(strict_types=1);

namespace Codeception\Lib\Generator\Shared;

use Codeception\Internal\ActorGenerator;

trait Classname
{
    protected function removeSuffix(string $classname, string $suffix): string
    {
        return preg_replace('~(?:' . preg_quote($suffix, '~') . ')?(?:\.php)?$~', '', $classname) ?? $classname;
    }

    protected function supportNamespace(): string
    {
        return ActorGenerator::supportNamespace($this->settings ?? []) . '\\';
    }
}

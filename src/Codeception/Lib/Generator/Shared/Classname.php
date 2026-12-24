<?php

declare(strict_types=1);

namespace Codeception\Lib\Generator\Shared;

use Codeception\Internal\ActorGenerator;

trait Classname
{
    protected function removeSuffix(string $classname, string $suffix): string
    {
        $classname = preg_replace('~\.php$~', '', $classname);
        return $suffix !== '' && str_ends_with($classname, $suffix) ? substr($classname, 0, -strlen($suffix)) : $classname;
    }

    protected function supportNamespace(): string
    {
        return isset($this->settings) ? ActorGenerator::supportNamespace($this->settings) . '\\' : '\\';
    }
}

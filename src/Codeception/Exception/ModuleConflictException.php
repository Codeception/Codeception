<?php

declare(strict_types=1);

namespace Codeception\Exception;

class ModuleConflictException extends \Exception
{
    public function __construct(object|string $module, object|string $conflicting, string $reason = '')
    {
        [$a, $b] = array_map(static fn(object|string $m) => is_object($m) ? $m::class : $m, [$module, $conflicting]);
        parent::__construct("$a module conflicts with $b\n\n--\nThis usually happens when you enable two modules with the same actions, disable one of them or use parts. $reason");
    }
}

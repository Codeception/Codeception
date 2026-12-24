<?php

declare(strict_types=1);

namespace Codeception\Lib\Actor\Shared;

use Codeception\Util\Debug;

trait Pause
{
    public function pause(array $vars = []): void
    {
        Debug::pause(['I' => $this] + $vars, debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 2)[1]['object'] ?? null);
    }
}

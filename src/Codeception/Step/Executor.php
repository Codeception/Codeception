<?php

declare(strict_types=1);

namespace Codeception\Step;

use Codeception\Lib\ModuleContainer;
use Codeception\Step;

class Executor extends Step
{
    public function __construct(private readonly \Closure $callable)
    {
        parent::__construct('execute callable function');
    }

    public function run(?ModuleContainer $container = null)
    {
        return $container instanceof \Codeception\Internal\DryModules ? null : ($this->callable)();
    }
}

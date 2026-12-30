<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Step\Executor;

abstract class Actor
{
    use Lib\Actor\Shared\Comment;
    use Lib\Actor\Shared\Pause;

    public function __construct(protected readonly Scenario $scenario)
    {
    }

    protected function getScenario(): Scenario
    {
        return $this->scenario;
    }

    public function wantTo(string $text): void
    {
    }

    public function wantToTest(string $text): void
    {
    }

    /**
     * @return static
     */
    public function execute(\Closure $callable): self
    {
        $this->scenario->runStep(new Executor($callable));
        return $this;
    }

    public function __call(string $method, array $arguments)
    {
        throw new \RuntimeException('Call to undefined method ' . static::class . "::$method, run `codecept build` after changing modules");
    }
}

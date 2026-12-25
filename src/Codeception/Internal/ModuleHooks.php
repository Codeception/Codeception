<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Event\FailEvent;
use Codeception\Event\StepEvent;
use Codeception\Event\SuiteEvent;
use Codeception\Event\TestEvent;
use Codeception\Events;
use Codeception\Exception\ThrowableWrapper;
use Codeception\Lib\ModuleContainer;
use Codeception\Module;
use Codeception\Step;
use Codeception\Step\Meta;
use Codeception\Test\Cest;
use Codeception\Test\TestCaseWrapper;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final class ModuleHooks implements EventSubscriberInterface
{
    /** Modules come before listeners that don't ask for a priority. */
    private const int PRIORITY = 1;

    /** @var array<string, Module[]> */
    private array $implementing = [];

    /** @var \Throwable[] */
    private array $problems = [];

    private bool $isFailureKnown = false;

    private bool $isSuiteFinished = false;

    public ?Module $coverage = null;

    public function __construct(private readonly ModuleContainer $container)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return array_map(static fn(string $method) => [$method, self::PRIORITY], [
            Events::SUITE_BEFORE => 'beforeSuite',
            Events::SUITE_AFTER => 'afterSuite',
            Events::TEST_START => 'startTest',
            Events::TEST_BEFORE => 'before',
            Events::TEST_FAIL => 'failed',
            Events::TEST_ERROR => 'failed',
            Events::TEST_AFTER => 'after',
            Events::STEP_BEFORE => 'beforeStep',
            Events::STEP_AFTER => 'afterStep',
        ]);
    }

    /** @return \Throwable[] */
    public function takeProblems(): array
    {
        [$problems, $this->problems] = [$this->problems, []];
        return $problems;
    }

    public function beforeSuite(SuiteEvent $event): void
    {
        foreach ($this->implementing('_beforeSuite') as $module) {
            $module->_beforeSuite($event->getSettings());
        }
    }

    public function afterSuite(): void
    {
        if (!$this->isSuiteFinished) {
            $this->isSuiteFinished = true;
            $this->callAll('_afterSuite');
        }
    }

    public function startTest(): void
    {
        $this->isFailureKnown = false;
        $this->problems = [];
    }

    public function before(TestEvent $event): void
    {
        $test = $event->getTest();
        ($test instanceof Cest || $test instanceof TestCaseWrapper) && $test->prepare();
        foreach ($this->implementing('_before') as $module) {
            $module->_before($test);
        }
    }

    public function failed(FailEvent $event): void
    {
        if (!$this->isFailureKnown) {
            $this->isFailureKnown = true;
            $fail = $event->getFail();
            $this->callAll('_failed', $event->getTest(), $fail instanceof \Exception ? $fail : new ThrowableWrapper($fail));
        }
    }

    public function after(TestEvent $event): void
    {
        $this->isFailureKnown = true;
        $this->callAll('_after', $event->getTest());
        $this->callAll('_resetConfig');
    }

    private static function concernsModules(Step $step): bool
    {
        return !$step instanceof Meta || $step->isSentence;
    }

    public function beforeStep(StepEvent $event, string $name, EventDispatcherInterface $dispatcher): void
    {
        $modules = $this->implementing('_beforeStep');
        if (!$modules) {
            $dispatcher->removeListener($name, [$this, 'beforeStep']);
            return;
        }
        foreach (self::concernsModules($event->getStep()) ? $modules : [] as $module) {
            $module->_beforeStep($event->getStep());
        }
    }

    public function afterStep(StepEvent $event, string $name, EventDispatcherInterface $dispatcher): void
    {
        $modules = $this->implementing('_afterStep');
        if (!$modules) {
            $dispatcher->removeListener($name, [$this, 'afterStep']);
            return;
        }
        foreach (self::concernsModules($event->getStep()) ? array_reverse($modules) : [] as $module) {
            $module->_afterStep($event->getStep());
        }
    }

    /** Hooks that clean up are called no matter whether another module fails. */
    private function callAll(string $hook, mixed ...$arguments): void
    {
        $modules = $this->implementing($hook);
        foreach ($modules ? array_reverse($modules) : [] as $module) {
            try {
                $module->$hook(...$arguments);
            } catch (\Throwable $e) {
                $this->problems[] = $e;
            }
        }
    }

    /** @return Module[] */
    private function implementing(string $hook): array
    {
        return $this->implementing[$hook] ??= array_values(array_filter(
            [...array_values($this->container->all()), ...$this->coverage ? [$this->coverage] : []],
            static fn(object $module) => $hook === '_resetConfig' || new \ReflectionMethod($module, $hook)->class !== Module::class,
        ));
    }
}

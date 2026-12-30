<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Scenario;
use Codeception\Step;
use Codeception\Step\Argument\FormattedOutput;
use Codeception\Test\Interfaces\ScenarioDriven;
use Codeception\Test\TestCaseWrapper;
use Codeception\TestInterface;
use PHPUnit\Framework\Constraint\Constraint;

final class Memory
{
    private const array STEPS = [Step\Action::class => 1, Step\Assertion::class => 1, Step\Condition::class => 1, Step\ConditionalAssertion::class => 1, Step\Meta::class => 1, Step\Retry::class => 1, Step\TryTo::class => 1];

    private int $usage;

    public private(set) ?\Throwable $failure = null;

    public function __construct()
    {
        $this->usage = memory_get_usage();
    }

    public function release(TestInterface $test, array $services): void
    {
        // destructors may warn or throw
        set_error_handler(null);
        try {
            $test->getMetadata()->shareServices($services);
            $scenario = match (true) {
                $test instanceof TestCaseWrapper => $test->release(),
                $test instanceof ScenarioDriven => $test->getScenario(),
                default => null,
            };
            $scenario && self::releaseSteps($scenario);
            if (memory_get_usage() > 2 * $this->usage) {
                gc_collect_cycles();
                $this->usage = memory_get_usage();
            }
        } catch (\Throwable $e) {
            $this->failure ??= $e;
        } finally {
            restore_error_handler();
        }
    }

    public static function releaseSteps(Scenario $scenario): void
    {
        static $forget = null, $forgetCode = null, $replace = null;
        $forget ??= \Closure::bind(static fn(Scenario $scenario) => $scenario->metaCall = [], null, Scenario::class);
        $forgetCode ??= \Closure::bind(static fn(Step\Executor $step) => $step->callable = static fn() => null, null, Step\Executor::class);
        $replace ??= \Closure::bind(static fn(Step $step, array $arguments) => $step->arguments = $arguments, null, Step::class);
        $forget($scenario);
        foreach ($scenario->getSteps() as $step) {
            $step instanceof Step\Executor && $forgetCode($step);
            for ($one = $step; $one; $one = $one === $step ? $step->getMetaStep() : null) {
                $arguments = $one->getArguments();
                if (self::holdsObjects($arguments) && isset(self::STEPS[$one::class])) {
                    $printed = array_map(self::printed(...), $arguments);
                    $printed === $arguments || $replace($one, $printed);
                }
            }
        }
    }

    private static function holdsObjects(array $arguments): bool
    {
        foreach ($arguments as $argument) {
            if (is_object($argument) || is_array($argument)) {
                return true;
            }
        }
        return false;
    }

    private static function printed(mixed $argument, int $depth = 0): mixed
    {
        if (is_array($argument)) {
            return match (true) {
                $depth > 7 => '...',
                array_any($argument, static fn(mixed $item) => is_array($item) || is_object($item)) => array_map(static fn(mixed $item) => self::printed($item, $depth + 1), $argument),
                default => $argument,
            };
        }
        return match (true) {
            !is_object($argument), $argument instanceof FormattedOutput, $argument instanceof \UnitEnum => $argument,
            $argument instanceof \PHPUnit\Framework\MockObject\Stub => \Closure::bind(static fn() => Step::nameStub($argument), null, Step::class)(),
            $argument instanceof \Stringable, $argument instanceof Constraint => get_debug_type($argument),
            default => \Closure::bind(static fn() => Step::simplify($argument), null, Step::class)(),
        };
    }
}

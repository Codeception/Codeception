<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Exception\Failure;
use Codeception\Exception\Incomplete;
use Codeception\Exception\Skipped;
use Codeception\Util\ReflectionHelper;
use DeepCopy\DeepCopy;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Facade;
use PHPUnit\Event\Test\Finished;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\IncompleteTest;
use PHPUnit\Framework\SkippedTest;
use PHPUnit\Framework\TestCase;
use PHPUnit\Metadata\Api\CodeCoverage;
use PHPUnit\Metadata\Api\Requirements;
use PHPUnit\Runner\DeprecationCollector\Collector;
use PHPUnit\Runner\DeprecationCollector\Facade as DeprecationCollector;
use PHPUnit\Runner\Version;
use PHPUnit\TextUI\Configuration\Builder;
use PHPUnit\TextUI\Configuration\Registry;
use PHPUnit\Util\DeepCloner;

final class PhpUnit
{
    private static ?Emitter $emitter = null;

    public static function isInstalled(): bool
    {
        static $isInstalled = null;
        return $isInstalled ??= class_exists(Version::class);
    }

    public static function assertions(): int
    {
        return self::isInstalled() ? Assert::getCount() : 0;
    }

    public static function resetAssertions(): void
    {
        self::isInstalled() && Assert::resetCount();
    }

    public static function version(): string
    {
        return self::isInstalled() ? Version::id() : '';
    }

    public static function withInstallHint(string $message): string
    {
        return !self::isInstalled() && preg_match('~"PHPUnit\\\\~', $message) ? "$message\nInstall phpunit/phpunit, which this code needs" : $message;
    }

    /** Assertions and test cases of PHPUnit rely on its configuration. */
    public static function prepare(): void
    {
        if (!self::isInstalled() || self::isConfigured()) {
            return;
        }
        new Builder()->build(['--no-configuration']);
        DeprecationCollector::init();
        self::$emitter = Facade::emitter();
        // a sealed facade rejects the subscribers of bootstrap files, but unsealed events pile up
        PhpUnitAccelerator::start() || Facade::instance()->seal();
    }

    private static function isConfigured(): bool
    {
        try {
            Registry::get();
            return true;
        } catch (\Error) {
            return false;
        }
    }

    public static function forgetDeprecations(): void
    {
        if (!self::isInstalled()) {
            return;
        }
        $collector = DeprecationCollector::collector();
        $collector instanceof Collector && $collector->testPrepared();
    }

    public static function run(TestCase $case): void
    {
        static $run = null;
        // renamed in PHPUnit 13.4
        $run ??= method_exists($case, 'runBare') ? 'runBare' : 'runLifecycle';
        try {
            $case->$run();
        } finally {
            self::$emitter && self::isEndOfTestsWatched() && self::$emitter->testFinished($case->valueObjectForEvents(), $case->numberOfAssertionsPerformed());
        }
        // PHPUnit doesn't throw exceptions of the types that a test registers as failures
        $case->status()->isFailure() && Assert::fail($case->status()->message());
    }

    private static function isEndOfTestsWatched(): bool
    {
        static $dispatcher = null;
        try {
            $dispatcher ??= ReflectionHelper::readPrivateProperty(ReflectionHelper::readPrivateProperty(Facade::instance(), 'deferringDispatcher'), 'dispatcher');
            return !empty(ReflectionHelper::readPrivateProperty($dispatcher, 'subscribers')[Finished::class]);
        } catch (\ReflectionException) {
            return true;
        }
    }

    /** @return array{mixed, int} */
    public static function stateOf(TestCase $case): array
    {
        return [$case->status(), $case->numberOfAssertionsPerformed()];
    }

    /** @param array{mixed, int} $state */
    public static function restoreState(TestCase $case, array $state): void
    {
        static $restore = null;
        $restore ??= \Closure::bind(static fn(TestCase $case, mixed $status) => $case->status = $status, null, TestCase::class);
        $state[1] > 0 && $case->addToAssertionCount($state[1]);
        $restore($case, $state[0]);
    }

    public static function statusOf(\Throwable $fail): ?Status
    {
        return match (true) {
            $fail instanceof Incomplete, $fail instanceof IncompleteTest => Status::Incomplete,
            $fail instanceof Skipped, $fail instanceof SkippedTest => Status::Skipped,
            self::isFailedAssertion($fail) => Status::Failure,
            default => null,
        };
    }

    public static function isFailedAssertion(\Throwable $fail): bool
    {
        return $fail instanceof Failure || $fail instanceof AssertionFailedError;
    }

    public static function skipped(string $reason): \Throwable
    {
        return self::isInstalled() ? self::thrownBy(static fn() => Assert::markTestSkipped($reason)) : new Skipped($reason);
    }

    public static function incomplete(string $reason): \Throwable
    {
        return self::isInstalled() ? self::thrownBy(static fn() => Assert::markTestIncomplete($reason)) : new Incomplete($reason);
    }

    private static function thrownBy(\Closure $code): \Throwable
    {
        try {
            $code();
        } catch (\Throwable $e) {
            return $e;
        }
        throw new \LogicException('Nothing was thrown');
    }

    public static function meetsRequirements(\ReflectionClass $class, \ReflectionMethod $method): bool
    {
        return self::missingRequirements($class, $method) === [];
    }

    public static function skipUnlessRequirementsAreMet(\ReflectionClass $class, \ReflectionMethod $method): void
    {
        $missing = self::missingRequirements($class, $method);
        $missing && Assert::markTestSkipped(implode("\n", $missing));
    }

    private static function missingRequirements(\ReflectionClass $class, \ReflectionMethod $method): array
    {
        return new Requirements(Facade::emitter())->requirementsNotSatisfiedFor($class->name, $method->name);
    }

    /**
     * @param class-string $class
     * @param non-empty-string $method
     * @return array{array, array}
     */
    public static function coverageTargets(string $class, string $method): array
    {
        if (!self::isInstalled()) {
            return [[], []];
        }
        $metadata = new CodeCoverage();
        return [$metadata->coversTargets($class, $method)->asArray(), $metadata->usesTargets($class, $method)->asArray()];
    }

    public static function deepClone(mixed $value): mixed
    {
        return class_exists(DeepCloner::class) ? DeepCloner::clone($value) : new DeepCopy()->copy($value);
    }

    /** Only the error handler of PHPUnit tells the test cases about deprecations, which they may expect. */
    public static function addDeprecation(string $message): void
    {
        if (!self::isInstalled()) {
            return;
        }
        $collector = DeprecationCollector::collector();
        if ($message !== '' && property_exists($collector, 'deprecations')) {
            (fn() => $this->deprecations[] = $message)->call($collector);
        }
    }
}

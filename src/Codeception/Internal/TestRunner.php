<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Event\FailEvent;
use Codeception\Event\TestEvent;
use Codeception\Events;
use Codeception\Exception\InvalidTestException;
use Codeception\ResultAggregator;
use Codeception\Test\Cest;
use Codeception\Test\Descriptor;
use Codeception\Test\Test;
use Codeception\Test\TestCaseWrapper;
use Codeception\TestInterface;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Runner\DeprecationCollector\Facade as DeprecationCollector;
use Symfony\Component\EventDispatcher\EventDispatcher;

final readonly class TestRunner
{
    public function __construct(
        private EventDispatcher $dispatcher,
        private ModuleHooks $hooks,
        private string $suite,
        private ResultAggregator $result,
        private bool $reportUseless = false,
    ) {
    }

    public function run(TestInterface $test, ?\Throwable $failure = null, ?Coverage $coverage = null): Outcome
    {
        $this->dispatcher->dispatch(new TestEvent($test), Events::TEST_START);
        $time = 0.0;
        $assertions = 0;
        $isStarted = false;
        $thrown = null;
        try {
            if ($failure ??= $this->unmetDependency($test)) {
                throw $failure;
            }
            $this->failIfBlocked($test);
            $isStarted = true;
            $this->fireForGroups(Events::TEST_BEFORE, new TestEvent($test));
            $this->dispatcher->dispatch(new TestEvent($test), Events::TEST_BEFORE);
            $this->failIfBlocked($test);
            Assert::resetCount();
            DeprecationCollector::collector()->testPrepared();
            $start = hrtime(true);
            try {
                $coverage?->start($test);
                $test->test();
            } finally {
                $time = (hrtime(true) - $start) / 1e9;
                $assertions = $test instanceof Test ? $test->getNumAssertions() : Assert::getCount();
            }
        } catch (\Throwable $thrown) {
            // PHPUnit counts a call of `fail()`, which doesn't assert anything
            if ($thrown instanceof AssertionFailedError && ($thrown->getTrace()[0]['class'] ?? '') === Assert::class && $thrown->getTrace()[0]['function'] === 'fail') {
                $assertions--;
            }
        }
        $fails = array_values(array_filter([...$test->getMetadata()->getSoftFailures(), $thrown]));
        if ($problem = $coverage?->stop($test, !$fails, $time)) {
            $fails[] = $problem;
        }
        $status = $this->status($test, $fails, $assertions);
        if ($status === Status::Useless) {
            $fails[] = new UselessTest($assertions === 0 ? 'This test did not perform any assertions' : "This test indicates it does not perform assertions but $assertions assertions were performed");
        }
        $fail = array_find(array_reverse($fails), static fn(\Throwable $fail) => Status::of($fail) === $status);
        $fails = [...$fails, ...$test instanceof Cest ? $test->hookFailures : []];
        $problem = null;
        try {
            $this->report($test, $fail, $time);
            if ($isStarted) {
                $this->fireForGroups(Events::TEST_AFTER, new TestEvent($test, $time));
                $this->dispatcher->dispatch(new TestEvent($test, $time), Events::TEST_AFTER);
            }
            if ($problems = $this->hooks->takeProblems()) {
                $status = Status::Error;
                $fails = [...$fails, ...$problems];
                $this->dispatcher->dispatch(new FailEvent($test, end($problems), $time), Events::TEST_ERROR);
            }
            $this->result->remember(Descriptor::getTestSignature($test), $status === Status::Success);
            $this->dispatcher->dispatch(new TestEvent($test, $time), Events::TEST_END);
        } catch (\Throwable $problem) { // of a listener: it ends the run, but must not hide what happened to the test
        }
        return new Outcome($test, $status, $time, max(0, $assertions), $this->suite, $fails, $problem);
    }

    private function report(TestInterface $test, ?\Throwable $fail, float $time): void
    {
        [$name, $event] = $fail
            ? [Status::of($fail)->event(), new FailEvent($test, $fail, $time)]
            : [Events::TEST_SUCCESS, new TestEvent($test, $time)];
        $this->fireForGroups($name, $event);
        $this->dispatcher->dispatch($event, $name);
    }

    private function failIfBlocked(TestInterface $test): void
    {
        $metadata = $test->getMetadata();
        if ($metadata->isBlocked()) {
            throw $metadata->getSkip() !== null
                ? new \PHPUnit\Framework\SkippedWithMessageException($metadata->getSkip())
                : new \PHPUnit\Framework\IncompleteTestError((string) $metadata->getIncomplete());
        }
    }

    /** @param \Throwable[] $fails */
    private function status(TestInterface $test, array $fails, int $assertions): Status
    {
        foreach ([Status::Error, Status::Failure, Status::Incomplete, Status::Skipped] as $status) {
            if (array_any($fails, static fn(\Throwable $fail) => Status::of($fail) === $status)) {
                return $status;
            }
        }
        $expectsNone = $test instanceof TestCaseWrapper && ($test->getTestCase()->doesNotPerformAssertions() || $test->getMetadata()->getParam('doesnotperformassertions') !== null);
        return $this->reportUseless && ($assertions === 0) !== $expectsNone ? Status::Useless : Status::Success;
    }

    private function fireForGroups(string $name, TestEvent $event): void
    {
        foreach ($event->getTest()->getMetadata()->getGroups() as $group) {
            $this->dispatcher->hasListeners("$name.$group") && $this->dispatcher->dispatch($event, "$name.$group");
        }
    }

    private function unmetDependency(TestInterface $test): ?\Throwable
    {
        $name = array_find(TestOrder::dependenciesOf($test), fn(string $name) => !$this->result->hasPassed($name));
        if ($name === null) {
            return null;
        }
        [$class, $method] = explode(':', str_contains($name, ':') ? $name : TestOrder::className($test) . ":$name");
        return $test instanceof TestCaseWrapper && $method !== 'class' && class_exists($class) && !method_exists($class, $method)
            ? new InvalidTestException("This test depends on $name, which does not exist")
            : new \PHPUnit\Framework\SkippedWithMessageException("This test depends on $name to pass");
    }
}

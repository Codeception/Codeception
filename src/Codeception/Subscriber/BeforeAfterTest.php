<?php

declare(strict_types=1);

namespace Codeception\Subscriber;

use Codeception\Event\SuiteEvent;
use Codeception\Events;
use Codeception\Suite;
use Codeception\Test\Test;
use Codeception\Test\TestCaseWrapper;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

use function call_user_func;
use function is_callable;

class BeforeAfterTest implements EventSubscriberInterface
{
    use Shared\StaticEventsTrait;

    /**
     * @var array<string, string|int[]|string[]>
     */
    protected static array $events = [
        Events::SUITE_BEFORE => 'beforeClass',
        Events::SUITE_AFTER  => ['afterClass', 100]
    ];

    public function beforeClass(SuiteEvent $event): void
    {
        foreach ($this->getOneTestPerClass($event->getSuite()) as $test) {
            $this->executeMethods($test, $test->getMetadata()->getBeforeClassMethods());
        }
    }

    public function afterClass(SuiteEvent $event): void
    {
        foreach ($this->getOneTestPerClass($event->getSuite()) as $test) {
            $this->executeMethods($test, $test->getMetadata()->getAfterClassMethods());
        }
    }

    /**
     * All tests of a class hold its before/after class methods, because any of them can be filtered out.
     * The methods must be executed only once, so only the first test of each class in the suite is returned.
     *
     * @return Test[]
     */
    private function getOneTestPerClass(Suite $suite): array
    {
        $tests = [];
        foreach ($suite->getTests() as $test) {
            if ($test instanceof TestCaseWrapper) {
                $tests[$test->getTestCase()::class] ??= $test;
            } else {
                $tests[] = $test;
            }
        }

        return $tests;
    }

    private function executeMethods(Test $test, array $methods): void
    {
        if ($test instanceof TestCaseWrapper) {
            $test = $test->getTestCase();
        }

        foreach ($methods as $method) {
            if (is_callable([$test, $method])) {
                call_user_func([$test, $method]);
            }
        }
    }
}

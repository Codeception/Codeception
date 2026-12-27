<?php

declare(strict_types=1);

namespace Tests\Unit\Test;

use Codeception\Exception\Incomplete;
use Codeception\Internal\ModuleHooks;
use Codeception\Internal\Status;
use Codeception\Internal\TestRunner;
use Codeception\ResultAggregator;
use Codeception\Test\Test;
use Codeception\Test\TestCaseWrapper;
use Codeception\Test\Unit;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Tests\Support\UnitTestCase;

final class TestRunnerTest extends UnitTestCase
{
    public function testTellsWhichTestsOfAFormatCannotBeExecuted(): void
    {
        $test = new class ('testIt') extends Unit {
        };
        $outcome = new TestRunner(new EventDispatcher(), new ModuleHooks(self::container()), 'Unit', new ResultAggregator())->run($test);
        self::assertSame(Status::Error, $outcome->status);
        self::assertSame($test::class . " can't be executed, as it doesn't extend " . Test::class, $outcome->getFail()?->getMessage());
    }

    public function testRunsATestAgainWithANewTestCase(): void
    {
        $case = new class ('testIt') extends Unit {
            public int $runs = 0;

            public function testIt(): void
            {
                self::assertSame(1, ++$this->runs);
            }
        };
        $first = clone $case;
        $test = new TestCaseWrapper($first);
        $runner = new TestRunner(new EventDispatcher(), new ModuleHooks(self::container()), 'Unit', new ResultAggregator());
        self::assertSame(Status::Success, $runner->run($test)->status);
        $test->renew($case);
        self::assertSame(Status::Success, $runner->run($test)->status);
        self::assertSame([1, 1], [$first->runs, $case->runs]);
        self::assertSame($case, $test->getTestCase());
        self::assertSame($test->getMetadata(), $case->getMetadata());
    }

    public function testCountsOnlyDefectsAsSoftFailures(): void
    {
        $test = new TestCaseWrapper(new class ('testIt') extends Unit {
            public function testIt(): void
            {
                $this->getMetadata()->addSoftFailure(new Incomplete('to do'));
            }
        });
        $outcome = new TestRunner(new EventDispatcher(), new ModuleHooks(self::container()), 'Unit', new ResultAggregator())->run($test);
        self::assertSame([Status::Incomplete, 0], [$outcome->status, $outcome->softFailures()]);
    }
}

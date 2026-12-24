<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Event\FailEvent;
use Codeception\Event\TestEvent;
use Codeception\Exception\TestParseException;
use Codeception\Exception\UselessTestException;
use Codeception\Internal\Outcome;
use Codeception\Internal\Status;
use Codeception\ResultAggregator;
use Codeception\Suite;
use Codeception\Test\Cept;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\IncompleteTestError;
use PHPUnit\Framework\SkippedWithMessageException;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Tests\Support\UnitTestCase;

final class ResultAggregatorTest extends UnitTestCase
{
    private static function outcome(Status $status, int $assertions = 1): Outcome
    {
        return new Outcome(new Cept('Any', __FILE__), $status, 0.1, $assertions, 'Unit', $status === Status::Success ? [] : [new \Exception('x')]);
    }

    public function testCounts(): void
    {
        $result = new ResultAggregator();
        foreach (Status::cases() as $status) {
            $result->add(self::outcome($status, 2));
        }
        $result->add(self::outcome(Status::Success));
        self::assertSame([2, 1, 1, 1, 1, 1], [$result->successfulCount(), $result->failureCount(), $result->errorCount(), $result->skippedCount(), $result->incompleteCount(), $result->uselessCount()]);
        self::assertSame([7, 13, 2, false], [$result->count(), $result->assertionCount(), $result->defects(), $result->wasSuccessful()]);
        self::assertSame([1, 1, 1, 1, 1], array_map(count(...), [$result->failures(), $result->errors(), $result->skipped(), $result->incomplete(), $result->useless()]));
        self::assertSame('x', $result->failures()[0]->getFail()->getMessage());
    }

    public function testAcceptsReportsOfExtensions(): void
    {
        $result = new ResultAggregator();
        $event = new FailEvent(new Cept('Any', __FILE__), new \Exception('x'), 1.5);
        foreach (['addError', 'addFailure', 'addSkipped', 'addIncomplete', 'addUseless'] as $method) {
            $result->$method($event);
        }
        self::assertSame([1, 1, 1, 1, 1], [$result->errorCount(), $result->failureCount(), $result->skippedCount(), $result->incompleteCount(), $result->uselessCount()]);
        self::assertSame([$event->getFail(), $event->getTest()], [$result->errors()[0]->getFail(), $result->errors()[0]->getTest()]);
    }

    #[TestWith([Status::Skipped, true])]
    #[TestWith([Status::Incomplete, true])]
    #[TestWith([Status::Useless, true])]
    #[TestWith([Status::Failure, false])]
    #[TestWith([Status::Error, false])]
    public function testDefectsAreNoSuccess(Status $status, bool $isSuccess): void
    {
        $result = new ResultAggregator();
        $result->add(self::outcome($status));
        self::assertSame($isSuccess, $result->wasSuccessful());
        self::assertSame(!$isSuccess, $status->isDefect());
    }

    public function testStopsAfterEnoughDefects(): void
    {
        $result = new ResultAggregator(maxDefects: 2);
        $result->add(self::outcome(Status::Failure));
        $result->add(self::outcome(Status::Skipped));
        self::assertFalse($result->shouldStop());
        $result->add(self::outcome(Status::Error));
        self::assertTrue($result->shouldStop());
    }

    public static function failures(): iterable
    {
        yield [new AssertionFailedError(), Status::Failure];
        yield [new SkippedWithMessageException(''), Status::Skipped];
        yield [new IncompleteTestError(), Status::Incomplete];
        yield [new UselessTestException(), Status::Useless];
        yield [new \TypeError(), Status::Error];
    }

    #[DataProvider('failures')]
    public function testExceptionsTellTheStatus(\Throwable $failure, Status $expected): void
    {
        self::assertSame($expected, Status::of($failure));
    }

    #[TestWith([Status::Failure, 1, 'failure'])]
    #[TestWith([Status::Error, 2, 'errors'])]
    #[TestWith([Status::Skipped, 1, 'skipped test'])]
    #[TestWith([Status::Useless, 3, 'useless tests'])]
    public function testStatusesHaveNames(Status $status, int $count, string $expected): void
    {
        self::assertSame($expected, $status->noun($count));
        self::assertMatchesRegularExpression('~^[ -\~]$~', $status->symbol(ascii: true));
    }

    public function testKeepsSignaturesOfVersion5(): void
    {
        $test = new Cept('Any', __FILE__);
        self::assertSame([0.0, 0.0, 0], [new TestEvent($test, null)->getTime(), new FailEvent($test, new \Exception(), null)->getTime(), new ResultAggregator()->warningCount()]);
        self::assertSame("Couldn't parse test 'ACest.php'", trim(new TestParseException('ACest.php')->getMessage()));
        self::assertSame('Unit', new Suite(new EventDispatcher(), 'Unit')->getName());
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Test;

use Codeception\Internal\ModuleHooks;
use Codeception\Internal\Status;
use Codeception\Internal\TestRunner;
use Codeception\ResultAggregator;
use Codeception\Test\Test;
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
}

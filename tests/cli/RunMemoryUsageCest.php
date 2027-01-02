<?php

declare(strict_types=1);

use Tests\Support\CliTester;

final class RunMemoryUsageCest
{
    public function _before(CliTester $I): void
    {
        $I->amInPath('tests/data/sandbox');
    }

    public function showMemoryUsageWithVerboseOption(CliTester $I): void
    {
        $I->executeCommand('run -v --no-ansi unit PassingTest.php');
        $I->seeShellOutputMatches('/\+ PassingTest: Me \(\d+\.\d+s, \d+\.\d+ MB\)/');
    }

    public function hideMemoryUsageWithoutVerboseOption(CliTester $I): void
    {
        $I->executeCommand('run --no-ansi unit PassingTest.php');
        $I->seeShellOutputMatches('/\+ PassingTest: Me \(\d+\.\d+s\)/');
    }

    public function summaryKeepsWholeRunPeakMemory(CliTester $I): void
    {
        $I->executeCommand('run -v --no-ansi unit MemoryUsageCest.php');

        $firstTestMemory = $I->grabFromOutput('/\+ MemoryUsageCest: Allocate memory \(\d+\.\d+s, (\d+\.\d+) MB\)/');
        $secondTestMemory = $I->grabFromOutput('/\+ MemoryUsageCest: Minimal memory \(\d+\.\d+s, (\d+\.\d+) MB\)/');
        $summaryMemory = $I->grabFromOutput('/Time: [\d:.]+, Memory: (\d+\.\d+) MB/');

        $I->assertGreaterThanOrEqual(60.0, (float) $firstTestMemory);
        $I->assertNotSame('', $secondTestMemory);
        $I->assertLessThan(60.0, (float) $secondTestMemory);
        $I->assertGreaterThanOrEqual(60.0, (float) $summaryMemory);
    }

    public function summaryIncludesPeakOfLastTest(CliTester $I): void
    {
        $I->executeCommand('run -v --no-ansi unit MemoryUsageCest.php:allocateMemory');

        $summaryMemory = $I->grabFromOutput('/Time: [\d:.]+, Memory: (\d+\.\d+) MB/');

        $I->assertGreaterThanOrEqual(60.0, (float) $summaryMemory);
    }

    public function summaryShowsWholeRunPeakWithoutVerboseOption(CliTester $I): void
    {
        $I->executeCommand('run --no-ansi unit MemoryUsageCest.php');

        $summaryMemory = $I->grabFromOutput('/Time: [\d:.]+, Memory: (\d+\.\d+) MB/');

        $I->assertGreaterThanOrEqual(60.0, (float) $summaryMemory);
    }
}

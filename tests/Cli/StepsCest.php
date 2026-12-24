<?php

declare(strict_types=1);

namespace Tests\Cli;

use Tests\Support\CliTester;

final class StepsCest
{
    public function triesAndRetriesActions(CliTester $I): void
    {
        $I->runCodecept('run', 'Steps', 'DecoratorsCest:triesAndRetries');
        $I->seeSuccess();
        $I->seeInOutput('OK (1 test');
    }

    public function recordsConditionalFailures(CliTester $I): void
    {
        $I->runCodecept('run', 'Steps', 'DecoratorsCest:carriesOnAfterFailures');
        $I->seeFailure();
        $I->seeInOutput("+'First'");
        $I->seeInOutput("+'Second'");
        $I->seeInOutput('Tests: 1, Assertions: 3, Failures: 2.');
    }

    public function buildsActorsWithoutRunningTests(CliTester $I): void
    {
        $I->runCodecept('build');
        $I->seeSuccess();
        $I->assertStringContainsString('function canSeeTitle(string $title)', $I->grabProjectFile('tests/Support/_generated/StepsTesterActions.php'));
    }
}

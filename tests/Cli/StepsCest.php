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

    public function printsEachStep(CliTester $I): void
    {
        foreach (['--steps', '--debug'] as $option) {
            $I->runCodecept('run', 'Unit', 'BrokenCest:/:(fails|passes)$/', $option);
            $I->seeInOutput("BrokenCest: Fails\nSignature: BrokenCest:fails\nTest: tests/Unit/BrokenCest.php:fails\nScenario --\n I assert same 4,3\n FAIL\n");
            $I->seeInOutput(" I assert true true\n PASSED\n");
        }
        $I->runCodecept('run', 'Unit', 'BrokenCest:dependsOnFailure', '--steps');
        $I->seeInOutput("Scenario --\n SKIPPED\nThis test depends on BrokenCest:fails to pass\n");
    }

    public function tellsHowOftenItRetries(CliTester $I): void
    {
        $I->runCodecept('run', 'Steps', 'DecoratorsCest:triesAndRetries', '--debug');
        foreach (['Failed to perform: Failed asserting that two strings', 'Retrying #1 in 1ms', 'Retrying #2 in 2ms'] as $text) {
            $I->seeInOutput($text);
        }
    }

    public function namesStepsOfTestCases(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/BadTest.php', '<?php class BadTest extends Codeception\Test\Unit { function testA() { $this->tester->assertSame(1, 2); } function testB() { $this->expectException(PHPUnit\Framework\AssertionFailedError::class); $this->tester->assertSame(1, 2); } }');
        $I->runCodecept('run', 'Unit', 'BadTest');
        $I->seeInOutput(' Step  Assert same 1,2');
        $I->seeInOutput('Tests: 2, Assertions: 3, Failures: 1.');
    }

    public function groupsStepsByTheirCalls(CliTester $I): void
    {
        $I->writeProjectFile('tests/Support/UnitTester.php', '<?php namespace Support; class UnitTester extends \Codeception\Actor { use _generated\UnitTesterActions; function signIn() { $this->comment("note"); $this->assertTrue(true); } }');
        $I->writeProjectFile('tests/Unit/PageCest.php', "<?php class PageCest { function signs(Support\UnitTester \$I) {\n\$I->signIn();\n\$I->signIn();\n} }");
        $I->runCodecept('run', 'Unit', 'PageCest', '--steps');
        $I->seeInOutput(str_repeat(" I sign in\n   note\n   I assert true true\n", 2));
    }

    public function callsActionsByTheirAliases(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Shop]}}}");
        $I->writeProjectFile('classes.php', '<?php class Shop extends Codeception\Module { static array $aliases = ["buy" => "order"]; function order($x) { echo "[ordered $x]"; } }');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a($I) { $I->buy("tea"); } }');
        $I->runCodecept('run');
        $I->seeInOutput('[ordered tea]');
    }

    public function decoratesActionsOfAnyKind(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Shop]}}}");
        $I->writeProjectFile('classes.php', '<?php class Shop extends Codeception\Module { function seeCount(int $n): int { $this->assertSame(1, $n); return $n; } function seeIt() {} function canSeeIt() { echo "[own]"; } }');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a(UnitTester $I) { $I->canSeeCount(2); $I->canSeeIt(); } }');
        $I->runCodecept('run');
        $I->seeInOutput('[own]');
        $I->seeInOutput('Tests: 1, Assertions: 1, Failures: 1.');
    }

    public function printsStepsOnceInAnyDirectory(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('my_generated/codeception.yml', 'suites: {Unit: {actor: UnitTester, modules: {enabled: [Asserts]}}}');
        $I->writeProjectFile('my_generated/tests/Unit/ACest.php', '<?php class ACest { function a(UnitTester $I) { $I->assertTrue(false); } }');
        $I->runCodecept('run', '-c', 'my_generated', '--steps');
        $I->seeInOutput("Scenario --\n I assert true false\n FAIL");
        $I->seeInOutput('$I->assertTrue(false) at tests/Unit/ACest.php:1');
    }

    public function rebuildsActorsWhenDecoratorsChange(CliTester $I): void
    {
        $settings = $I->grabProjectFile('tests/Steps.suite.yml');
        $I->writeProjectFile('tests/Steps.suite.yml', str_replace('    - Codeception\Step\TryTo', '', $settings));
        $I->runCodecept('run', 'Steps');
        $I->assertStringNotContainsString('function tryTo', $I->grabProjectFile('tests/Support/_generated/StepsTesterActions.php'));
        $I->writeProjectFile('tests/Steps.suite.yml', $settings);
        $I->runCodecept('run', 'Steps');
        $I->assertStringContainsString('function tryTo', $I->grabProjectFile('tests/Support/_generated/StepsTesterActions.php'));
    }
}

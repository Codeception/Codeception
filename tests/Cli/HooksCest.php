<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Codeception\Reporter\ReportPrinter;
use Tests\Support\CliTester;
use Tests\Support\Helper\Codecept;

final class HooksCest
{
    public function letsExtensionsPrepareWhatModulesNeed(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {modules: {enabled: [Needy]}, extensions: {enabled: [Early]}}}');
        $I->writeProjectFile('classes.php', '<?php
            class Early extends Codeception\Extension { static $events = ["suite.before" => ["start", 100], "test.before" => "late"]; function start() { echo "[early]"; } function late() { echo "[late]"; } }
            class Needy extends Codeception\Module { function _beforeSuite($s = []) { echo "[suite]"; } function _before(Codeception\TestInterface $t) { echo "[test]"; } }');
        $I->writeProjectFile('codeception.yml', str_replace('suites:', "bootstrap: ../classes.php\nsuites:", $I->grabProjectFile('codeception.yml')));
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->assertMatchesRegularExpression('~\[early\]\[suite\].*\[test\]\[late\]~s', $I->grabOutput());
    }

    public function callsNoHooksOfSuitesWithoutTests(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {modules: {enabled: [\\Notes]}, extensions: {enabled: [Hears]}}}");
        $I->writeProjectFile('classes.php', '<?php class Notes extends Codeception\Module { function _beforeSuite($s = []) { echo "[module]"; } }
            class Hears extends Codeception\Extension { static $events = ["suite.before" => "hear", "suite.after" => "hear"]; function hear() { echo "[event]"; } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '-g', 'nothing');
        $I->seeInOutput('No tests executed');
        $I->dontSeeInOutput('[module]');
        $I->dontSeeInOutput('[event]');
    }

    public function limitsReportersToTheirSuite(CliTester $I): void
    {
        $I->amInAProject('suites: {One: {extensions: {enabled: [DotReporter]}}, Two: {}}');
        $I->writeTest('ATest', 'function testFails() { $this->fail("first"); }', 'One');
        $I->writeTest('BTest', 'function testFails() { $this->fail("second"); }', 'Two');
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput("\nF\n");
        $I->seeInOutput('Two Tests (1)');
        $I->seeInOutput('There were 2 failures');
    }

    public function runsHooksOfCestsNoMatterWhatFails(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/HookCest.php', '<?php class HookCest {
            function _failed() { throw new Exception("in failed"); }
            function _after() { throw new Exception("in after"); }
            function skips(Codeception\Scenario $s) { $s->skip(); }
            function fails() { throw new Exception("original"); } }');
        $I->runCodecept('run', 'Unit', 'HookCest');
        $I->seeInOutput('Tests: 2, Assertions: 0, Errors: 4.');
        $I->seeInOutput('in failed');
    }

    public function keepsStateOfStepObjects(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/ObjectCest.php', '<?php class Page { } class Steps extends Support\UnitTester { public $state = 0; function __construct(Codeception\Scenario $s, public Page $page) { parent::__construct($s); } }
            class ObjectCest { function _before(Steps $I) { $I->state = 5; } function test(Steps $I) { $I->state === 5 || throw new Exception("lost"); } }');
        $I->runCodecept('run', 'Unit', 'ObjectCest');
        $I->seeInOutput('OK (1 test');
    }

    public function noticesEachFailureOfTheSameCommand(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {extensions: {enabled: [{RunBefore: {0: once, 1: once}}]}}}');
        $I->haveProgram('once', 'exit(@mkdir("lock") ? 3 : 0);');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('Process failed with exit code 3');
    }

    #[Examples("[['cd tests', 'mark made']]")]
    #[Examples('[["mark one\n", "mark made\n"]]')]
    public function separatesDependentCommands(CliTester $I, Example $example): void
    {
        $I->amInAProject("suites: {Unit: {extensions: {enabled: [{RunBefore: $example[0]}]}}}");
        $I->haveProgram('mark', 'touch($argv[1]);');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->grabProjectFile('made');
    }

    public function createsExtensionsWithParametersOfTheirOwn(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nextensions: {enabled: [Own]}\nsuites: {Unit: {}}");
        $I->writeProjectFile('classes.php', '<?php class Own extends Codeception\Extension { function __construct(array $config, array $options, public ?ArrayObject $more = null) { parent::__construct($config, $options); $this->writeln("own extension"); } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->seeInOutput('own extension');
    }

    public function givesExtensionsAllOptions(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nextensions: {enabled: [Asks]}\nsuites: {Unit: {}}");
        $I->writeProjectFile('classes.php', '<?php class Asks extends Codeception\Extension { static $events = ["suite.before" => "ask"]; function ask() { echo json_encode([$this->options["steps"], $this->options["html"], isset($this->options["no-ansi"])]); } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeInOutput('[false,false,false]');
    }

    public function restoresModulesAfterEachTest(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsupport_namespace: Support\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Counts]}}}");
        $I->writeProjectFile('classes.php', '<?php class Counts extends Codeception\Module { protected array $config = ["n" => 1];
            function change() { $this->_reconfigure(["n" => 2]); } function seeNumber($n) { $this->assertSame($n, $this->config["n"]); }
            function _failed(Codeception\TestInterface $t, $e) { echo "[failed hook]"; } }');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a($I) { $I->change(); $I->seeNumber(2); } function b($I) { $I->seeNumber(1); } function c($I) { $I->canSeeNumber(5); $I->seeNumber(1); } }');
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 3, Assertions: 4, Failures: 1.');
        $I->seeInOutput('[failed hook]');
    }

    public function givesModulesTheStepsOfFeatures(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Watch]}, gherkin: {contexts: {default: [Steps]}}}}");
        $I->writeProjectFile('classes.php', '<?php class Watch extends Codeception\Module { function _afterStep(Codeception\Step $step) { echo "[$step]"; } } class Steps { /** @Given I wait for (a) bus */ function wait() {} }');
        $I->writeProjectFile('tests/Unit/a.feature', "Feature: A\n Scenario: B\n  Given I wait for a bus\n");
        $I->runCodecept('run');
        $I->assertMatchesRegularExpression('~\[.*I wait for a bus.*\]~', $I->grabOutput());
    }

    public function limitsExtensionsToTheirSuite(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {First: {extensions: {enabled: [Counts]}}, Second: {}}");
        $I->writeProjectFile('classes.php', '<?php class Counts extends Codeception\Extension { static $events = ["test.after" => "count"]; function count($e) { echo "[{$e->getTest()->getName()}]"; } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS, 'First');
        $I->writeTest('BTest', 'function testB() ' . Codecept::PASS, 'Second');
        $I->runCodecept('run');
        $I->seeInOutput('[testA]');
        $I->dontSeeInOutput('[testB]');
    }

    public function callsNoFailedHookWhenOnlyAModuleFails(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {modules: {enabled: [\\Closes]}}}");
        $I->writeProjectFile('classes.php', '<?php class Closes extends Codeception\Module { function _after(Codeception\TestInterface $t) { throw new Exception("already closed"); } function _failed(Codeception\TestInterface $t, $e) { echo "[failed hook]"; } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('already closed');
        $I->dontSeeInOutput('[failed hook]');
    }

    public function announcesErrorsOfTearingDownAClass(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {extensions: {enabled: [Hears]}}}");
        $I->writeProjectFile('classes.php', '<?php class Hears extends Codeception\Extension { static $events = ["test.error" => "hear"]; function hear($e) { echo "[{$e->getFail()->getMessage()}]"; } }');
        $I->writeTest('ATest', 'static function tearDownAfterClass(): void { throw new Exception("still open"); } function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '--ext', ReportPrinter::class);
        $I->seeFailure();
        $I->seeInOutput('[still open]');
        $I->assertMatchesRegularExpression('~ATest: A\.+ERROR~', $I->grabOutput());
    }

    public function injectsModulesIntoPreparations(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/PreparedCest.php', '<?php class PreparedCest { private $module; protected function configure(Codeception\Module\Asserts $module) { $this->module = $module; } #[Codeception\Attribute\Prepare("configure")] function a() { $this->module->assertTrue(true); } }');
        $I->runCodecept('run', 'Unit', 'PreparedCest');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }

    public function wrapsHooksInHooks(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/NestedCest.php', '<?php use Codeception\Attribute as C; class NestedCest {
            #[C\Before("b"), C\After("c")] protected function a() { echo "a"; } protected function b() { echo "b"; } protected function c() { echo "c"; }
            #[C\Before("a"), C\After("a")] public function works() { echo "-test-"; }
            #[C\Before("b"), C\After("c")] public function fails() { echo "-fail-"; throw new Exception("done"); }
            protected function _after() { echo "protected"; } protected function _failed() { echo "protected"; } }');
        $I->runCodecept('run');
        $I->seeInOutput('bac-test-bac');
        $I->seeInOutput('b-fail-E');
        $I->dontSeeInOutput('protected');
    }

    public function executesNoTestThatAModuleCannotPrepare(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Broken]}}}");
        $I->writeProjectFile('classes.php', '<?php class Broken extends Codeception\Module { function _before(Codeception\TestInterface $t) { throw new Exception("in before"); } /** @Given it runs */ function runs() { throw new Exception("has run"); } }');
        $I->writeProjectFile('tests/Unit/ACept.php', '<?php throw new Exception("has run");');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a() { throw new Exception("has run"); } }');
        $I->writeProjectFile('tests/Unit/ATest.php', '<?php class ATest extends Codeception\Test\Unit { function testA() { throw new Exception("has run"); } }');
        $I->writeProjectFile('tests/Unit/a.feature', "Feature: A\n Scenario: B\n  Given it runs\n");
        $I->runCodecept('run');
        $I->seeInOutput('[Exception] in before');
        $I->dontSeeInOutput('has run');
        $I->seeInOutput('Tests: 4, Assertions: 0, Errors: 4.');
    }

    public function forgetsModulesOfFormerSuites(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Empty: {modules: {enabled: [\\Noisy]}}, First: {modules: {enabled: [\\Noisy]}}, Second: {}}");
        $I->writeProjectFile('classes.php', '<?php class Noisy extends Codeception\Module { function _beforeSuite($s = []) { echo "[suite]"; } function _before(Codeception\TestInterface $t) { echo "[noisy]"; } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS, 'First');
        $I->writeTest('BTest', 'function testB() ' . Codecept::PASS, 'Second');
        $I->writeProjectFile('tests/Empty/.gitkeep', '');
        $I->runCodecept('run', '--xml');
        $I->assertSame([1, 1], [substr_count($I->grabOutput(), '[noisy]'), substr_count($I->grabOutput(), '[suite]')]);
        $I->assertStringNotContainsString('name="Empty"', $I->grabProjectFile('out/report.xml'));
    }

    public function letsModulesSkipTests(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {modules: {enabled: [\\Needs]}}}");
        $I->writeProjectFile('classes.php', '<?php class Needs extends Codeception\Module { function _before(Codeception\TestInterface $t) { $t->getMetadata()->setSkip("no server"); } }');
        $I->writeTest('ATest', 'function testA() { $this->fail("has run"); }');
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->seeInOutput('Skipped: 1');
    }

    public function announcesErrorsOfModulesAfterATest(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {modules: {enabled: [\\Closes]}, extensions: {enabled: [Hears]}}}");
        $I->writeProjectFile('classes.php', '<?php class Closes extends Codeception\Module { function _after(Codeception\TestInterface $t) { throw new Exception("already closed"); } }
            class Hears extends Codeception\Extension { static $events = ["test.error" => "hear"]; function hear($e) { echo "[{$e->getFail()->getMessage()}]"; } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeInOutput('[already closed]');
    }

    public function tellsExtensionsWhatIsSelected(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nextensions: {enabled: [Asks]}\nsuites: {Unit: {}}");
        $I->writeProjectFile('classes.php', '<?php class Asks extends Codeception\Extension { static $events = ["suite.before" => "ask"]; function ask() { echo json_encode(array_map(fn($name) => $this->options[$name], ["filter", "groups", "excludeGroups", "report", "silent", "interactive"])); } }');
        $I->writeTest('ATest', '/** @group a */ function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '--filter', 'testA', '-g', 'a', '-x', 'b', '-x', 'c', '--report', '--no-interaction');
        $I->seeInOutput('["testA",["a"],["b","c"],true,false,false]');
        $I->runCodecept('run', '-o', 'settings: silent: true');
        $I->seeInOutput('[null,null,null,false,true,true]');
    }

    #[Examples('Skipped')]
    #[Examples('Incomplete')]
    public function callsTheHookOfFailuresOnlyForFailures(CliTester $I, Example $example): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/ACest.php', "<?php class ACest { function a() { PHPUnit\\Framework\\Assert::markTest$example[0](); } function _failed() { echo '[failed hook]'; } }");
        $I->runCodecept('run');
        $I->seeInOutput("$example[0]: 1.");
        $I->dontSeeInOutput('[failed hook]');
    }

    public function countsAssertionsOfModules(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsettings: {report_useless_tests: true}\nsuites: {Unit: {modules: {enabled: [\\Mocks]}}}");
        $I->writeProjectFile('classes.php', '<?php class Mocks extends Codeception\Module { static $test; function _before(Codeception\TestInterface $test) { self::$test = $test; } function _after(Codeception\TestInterface $test) { $test->addToAssertionCount(2); echo "[{$test->numberOfAssertionsPerformed()}]"; } }');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a() { Mocks::$test->addToAssertionCount(3); } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeInOutput('[5]');
        $I->seeInOutput('[3]');
        $I->seeInOutput('OK (2 tests, 4 assertions)');
    }
}

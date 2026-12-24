<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Attribute\Group;
use Codeception\Example;
use Tests\Support\CliTester;
use Tests\Support\Helper\Codecept;

final class ResultsCest
{
    #[Group('server')]
    #[Examples('Exception', 'Tests: 1, Assertions: 0, Errors: 1.')]
    #[Examples('Throwable', 'OK (1 test')]
    public function failsWhenItIsInterrupted(CliTester $I, Example $example): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('SlowTest', 'function testA() { try { touch("ready"); sleep(5); } catch (' . $example[0] . ') {} $this->assertTrue(true); } function testB() ' . Codecept::PASS);
        $I->interruptCodecept(15, 'ready', 'run');
        $I->seeFailure();
        $I->seeInOutput($example[1]);
        $I->seeInOutput('TERMINATED');
    }

    public function throwsOnlyLoudDeprecations(CliTester $I): void
    {
        $I->amInAProject("settings: {convert_deprecations_to_exceptions: true, error_level: E_ALL}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testSilent() { @trigger_error("quiet", E_USER_DEPRECATED); $this->assertTrue(true); } function testLoud() { trigger_error("loud", E_USER_DEPRECATED); }');
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 2, Assertions: 1, Errors: 1.');
    }

    public function complainsAboutTestsThatWouldNeverRun(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/PlainTest.php', '<?php class PlainTest { function testIt() {} }');
        $I->runCodecept('run', 'Unit');
        $I->seeFailure();
        $I->seeInOutput('PlainTest has to extend Codeception\Test\Unit');
    }

    public function reportsWhatFailsAfterATestHasPassed(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/AfterCest.php', '<?php class AfterCest { function _after() { throw new Exception("in after"); } function passes() {} }');
        $I->runCodecept('run', 'Unit', 'AfterCest');
        $I->seeFailure();
        $I->seeInOutput('[Exception] in after');
    }

    public function knowsTestsWithoutAssertions(CliTester $I): void
    {
        $I->amInAProject("settings: {report_useless_tests: true}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', '/** @doesNotPerformAssertions */ function testA() {} #[PHPUnit\Framework\Attributes\DoesNotPerformAssertions] function testB() {} function testC() {}');
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 3, Assertions: 0, Useless: 1.');
    }

    public function stopsAfterTheGivenNumberOfFailures(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', implode(' ', array_map(static fn(string $name) => "function test$name() { \$this->fail(); }", ['A', 'B', 'C'])));
        $I->runCodecept('run', '--fail-fast=2');
        $I->seeInOutput('Tests: 2, Assertions: 0, Failures: 2.');
        $I->runCodecept('run', '--no-exit');
        $I->seeSuccess();
        $I->seeInOutput('Failures: 3');
        $I->runCodecept('run', '--quiet');
        $I->seeFailure();
        $I->assertSame('', trim($I->grabOutput()));
    }

    #[Examples('binary', '"\xff"', '�')]
    #[Examples('name of a class', '\Support\UnitTester::class', '"Support\UnitTester"')]
    public function showsValuesOfExamples(CliTester $I, Example $example): void
    {
        $I->writeProjectFile('tests/Unit/ValueCest.php', "<?php class ValueCest { #[Codeception\\Attribute\\Examples($example[1])] function shows() {} }");
        $I->runCodecept('run', 'Unit', 'ValueCest');
        $I->seeInOutput($example[2]);
    }

    public function noticesFailuresOfRegisteredTypes(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() { $this->registerFailureType(DomainException::class); throw new DomainException("broken"); }');
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('Fail  broken');
    }

    public function showsFailuresThatListenersAdd(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nextensions: {enabled: [Late]}\nsuites: {Unit: {}}");
        $I->writeProjectFile('classes.php', '<?php class Late extends Codeception\Extension { static $events = ["test.after" => "keep", "result.print.after" => "add"]; private $test; function keep($e) { $this->test = $e->getTest(); } function add($e) { $e->getResult()->addError(new Codeception\Event\FailEvent($this->test, new Exception("too late"), 0)); } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('[Exception] too late');
    }

    public function failsIfADependencyDoesNotExist(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', '#[C\Depends("testTypo")] function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('This test depends on testTypo, which does not exist');
    }

    public function keepsTheExitCodeOfAnEndedProcess(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() { register_shutdown_function(fn() => exit(0)); exit(0); }');
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('DID NOT FINISH');
    }

    public function writesReportsAfterATestDeletedTheirDirectory(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() { mb_internal_encoding("ISO-8859-1"); Codeception\Util\FileSystem::deleteDir(codecept_output_dir()); ' . substr(Codecept::PASS, 1) . ' function testB() { $this->markTestSkipped("\xE4\xF6"); }');
        $I->runCodecept('run', '--xml');
        $I->seeSuccess();
        $I->assertStringContainsString('testB', $I->grabProjectFile('out/report.xml'));
    }

    #[Examples('test.fail')]
    #[Examples('test.after')]
    #[Examples('test.end')]
    public function reportsAFailureWhoseListenerBreaks(CliTester $I, Example $example): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {extensions: {enabled: [Breaks]}}}");
        $I->writeProjectFile('classes.php', "<?php class Breaks extends Codeception\\Extension { static \$events = ['$example[0]' => 'stop']; function stop() { throw new LogicException('listener broke'); } }");
        $I->writeTest('ATest', 'function testA() { $this->fail("real reason"); }');
        $I->runCodecept('run', '--xml');
        $I->seeFailure();
        $I->seeInOutput('real reason');
        $I->seeInOutput('listener broke');
        $I->assertStringContainsString('failures="1"', $I->grabProjectFile('out/report.xml'));
    }

    public function showsWhyATestFailedThatIsSkippedLater(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Shows]}}}");
        $I->writeProjectFile('classes.php', '<?php class Shows extends Codeception\Module { function seeNothing() { $this->fail("nothing there"); } function _failed(Codeception\TestInterface $t, $e) { echo "[{$e->getMessage()}]"; } }');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a($I, Codeception\Scenario $s) { $I->canSeeNothing(); $s->skip("later"); } }');
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('[nothing there]');
    }

    public function stopsTheNextSuitesToo(CliTester $I): void
    {
        $I->amInAProject('suites: {First: {}, Second: {}}');
        $I->writeTest('ATest', 'function testA() { $this->fail("stop here"); }', 'First');
        $I->writeTest('BTest', 'function testB() ' . Codecept::PASS, 'Second');
        $I->runCodecept('run', '--fail-fast');
        $I->seeFailure();
        $I->seeInOutput('Tests: 1, Assertions: 0, Failures: 1.');
        $I->dontSeeInOutput('Second Tests');
    }

    public function countsExpectationsOfMocks(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {report_useless_tests: true}}');
        $I->writeTest('ATest', 'function testA() { $mock = $this->createMock(Countable::class); $mock->expects($this->once())->method("count")->willReturn(1); count($mock); }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }

    public function respectsTheErrorLevelOfASuite(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {error_level: "E_ALL & ~E_USER_WARNING"}}');
        $I->writeTest('ATest', 'function testA() { trigger_error("ignored", E_USER_WARNING); $this->assertTrue(true); } function testB() { trigger_error("noticed", E_USER_NOTICE); }');
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 2, Assertions: 1, Errors: 1.');
        $I->seeInOutput('noticed');
    }

    public function keepsFailuresWhenItIsInterruptedLater(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'static function tearDownAfterClass(): void { posix_kill(getmypid(), SIGINT); usleep(1000); } function testA() { $this->fail("real reason"); }');
        $I->runCodecept('run', '--xml');
        $I->seeFailure();
        $I->seeInOutput('real reason');
        $I->assertStringContainsString('failures="1"', $I->grabProjectFile('out/report.xml'));
    }

    public function prefersTheReasonOfTheMethod(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php use Codeception\Attribute as C; #[C\Skip("whole class")] class ACest { #[C\Skip("BUG-123")] function a() {} }');
        $I->runCodecept('run', '-v');
        $I->seeInOutput('BUG-123');
        $I->dontSeeInOutput('whole class');
    }
}

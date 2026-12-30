<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Codeception\Exception\Skipped;
use Tests\Support\CliTester;
use Tests\Support\Helper\Codecept;

final class ResultsCest
{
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

    public function ignoresOtherClassesInFilesOfTests(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/ATest.php', '<?php class Shop { function testMode() {} } class ATest extends PHPUnit\Framework\TestCase { function testA() ' . Codecept::PASS . ' }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test, 1 assertion)');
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
        $I->writeTest('ATest', '#[PHPUnit\Framework\Attributes\DoesNotPerformAssertions] function testA() {} /** @doesNotPerformAssertions */ function testB() {}');
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 2, Assertions: 0, Useless: 1.');
    }

    public function stopsAfterTheGivenNumberOfFailures(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', implode(' ', array_map(static fn(string $name) => "function test$name() { \$this->fail(); }", ['A', 'B', 'C'])));
        $I->runCodecept('run', '--fail-fast=2');
        $I->seeInOutput('Tests: 2, Assertions: 0, Failures: 2.');
        $I->dontSeeInOutput('Artifacts:');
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

    #[Examples('#[C\Depends("testA")] function testA() {}', ['itself'], 'Tests: 1, Assertions: 0, Errors: 1.')]
    #[Examples('#[C\Depends("testB")] function testA() {} #[C\Depends("testA")] function testB() {}', ['itself, through ATest:testA', 'itself, through ATest:testB'], 'Tests: 2, Assertions: 0, Errors: 2.')]
    #[Examples('#[C\Depends("testC")] function testA() {} #[C\Depends("testA")] function testB() {} #[C\Depends("testB")] function testC() {} #[C\Depends("testA")] function testD() {}', ['itself, through ATest:testC, ATest:testB', 'depends on ATest:testA to pass'], 'Tests: 4, Assertions: 0, Errors: 3, Skipped: 1.')]
    public function failsIfATestDependsOnItself(CliTester $I, Example $example): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', $example[0]);
        $I->runCodecept('run', '-v');
        $I->seeFailure();
        foreach ([...$example[1], $example[2]] as $text) {
            $I->seeInOutput($text);
        }
    }

    #[Examples('register_shutdown_function(fn() => exit(0)); exit(0);')]
    #[Examples('eval("class Broken implements Countable {}");')]
    public function keepsTheExitCodeOfAnEndedProcess(CliTester $I, Example $example): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', "function testA() { $example[0] }");
        $I->runCodecept('run');
        $I->seeExitCode(125);
        $I->seeInOutput('DID NOT FINISH');
    }

    public function leavesTheExitCodeOfForkedProcessesAlone(CliTester $I): void
    {
        extension_loaded('pcntl') || throw new Skipped('Needs the extension pcntl');
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() { $child = pcntl_fork(); $child || exit(3); pcntl_waitpid($child, $status); $this->assertSame(3, pcntl_wexitstatus($status)); }');
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->dontSeeInOutput('DID NOT FINISH');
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

    #[Examples('--fail-fast=0')]
    #[Examples('--fail-fast=')]
    #[Examples('--fail-fast=yes')]
    public function stopsAfterTheFirstFailureWithoutANumber(CliTester $I, Example $example): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() { $this->fail(); } function testB() { $this->fail(); }');
        $I->runCodecept('run', $example[0]);
        $I->seeFailure();
        $I->seeInOutput('Tests: 1, Assertions: 0, Failures: 1.');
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
        extension_loaded('posix') || throw new \PHPUnit\Framework\SkippedWithMessageException('Needs the extension posix');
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

    public function namesTheInnermostStepThatFailed(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/InnerCest.php', '<?php class InnerCest { function a(\Support\UnitTester $I) { $I->execute(function () use ($I) { $I->assertTrue(true); $I->assertSame(1, 2); }); } }');
        $I->runCodecept('run', 'Unit', 'InnerCest');
        $I->seeInOutput(' Step  Assert same 1,2');
        $I->seeInOutput('3. $I->assertSame(1,2)');
    }

    public function showsStepsOnlyOfScenarios(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'CalculatorTest:adds', '--steps');
        $I->seeInOutput('CalculatorTest: Adds');
        $I->dontSeeInOutput('Scenario --');
    }

    public function showsErrorsWhenQuiet(CliTester $I): void
    {
        $I->runCodecept('run', 'Typo', '-q');
        $I->seeFailure();
        $I->assertSame("Suite 'Typo' could not be found", trim($I->grabOutput()));
    }

    public function tellsProcessesHowVerboseItIs(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() { $this->assertSame("1", getenv("SHELL_VERBOSITY")); }');
        $I->runCodecept('run', '-v');
        $I->seeSuccess();
    }

    public function leavesNoEventsInMemory(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() { $this->assertTrue((new ReflectionClass(PHPUnit\Event\Facade::emitter()))->isAnonymous()); }');
        $I->runCodecept('run');
        $I->seeSuccess();
    }

    public function getsTheSameResultsWithoutTheAccelerator(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', <<<'PHP'
            protected function setUp(): void { @trigger_error('early', E_USER_DEPRECATED); }
            function testEarly() { $this->expectUserDeprecationMessage('early'); }
            function testInTime() { $this->expectUserDeprecationMessage('in time'); @trigger_error('in time', E_USER_DEPRECATED); }
            function testPasses() { $this->assertTrue(true); }
            function testFails() { $this->fail('no'); }
            function testSkips() { $this->markTestSkipped('later'); }
            #[PHPUnit\Framework\Attributes\TestWith([1])] function testData($x) { $this->createMock(Countable::class)->count(); $this->assertSame(1, $x); }
            PHP);
        $results = [];
        foreach (['', '<?php namespace Codeception\Internal; class PhpUnitAccelerator { static function start(): bool { return false; } }'] as $code) {
            $I->willPrepend($code);
            $I->runCodecept('run', '--report');
            $I->seeInOutput('Successful: 3. Failed: 2. Skipped: 1.');
            $results[] = preg_replace('~\d+\.\d+|\d+:\d+~', '', $I->grabOutput());
        }
        $I->assertSame($results[0], $results[1]);
    }

    public function forgetsDeprecationsOfEarlierTests(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { #[Codeception\Attribute\Examples(1), Codeception\Attribute\Examples(2)] function a() { @trigger_error("old", E_USER_DEPRECATED); echo "[" . count(PHPUnit\Runner\DeprecationCollector\Facade::deprecations()) . "]"; } }');
        $I->runCodecept('run');
        $I->assertSame(2, substr_count($I->grabOutput(), '[1]'));
    }

    public function ignoresSubscribersOfPhpunit(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../subscriber.php\nsuites: {Unit: {}}");
        $I->writeProjectFile('subscriber.php', '<?php class Quiet implements PHPUnit\Event\Test\PreparedSubscriber { function notify(PHPUnit\Event\Test\Prepared $event): void { echo "[notified]"; } } PHPUnit\Event\Facade::instance()->registerSubscriber(new Quiet());');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->dontSeeInOutput('[notified]');
    }

    public function tellsSubscribersOfPhpunitThatTestsHaveFinished(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../subscriber.php\nsuites: {Unit: {}}");
        $I->writeProjectFile('subscriber.php', '<?php class Cleans implements PHPUnit\Event\Test\FinishedSubscriber { static $cleaned = []; function notify(PHPUnit\Event\Test\Finished $event): void { self::$cleaned[] = $event->test()->methodName(); } } PHPUnit\Event\Facade::instance()->registerSubscriber(new Cleans());');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS . ' function testB() { $this->fail(); } function testC() { $this->assertSame(["testA", "testB"], Cleans::$cleaned); }');
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 3, Assertions: 2, Failures: 1.');
    }

    public function freesWhatPassedTestsHold(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsettings: {memory_limit: 60M}\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Shop]}}}");
        $I->writeProjectFile('classes.php', '<?php class Shop extends Codeception\Module { function take(Goods $goods, array $more) { $this->assertNotNull($goods); } } class Goods { private $weight; private $self; function __construct() { $this->weight = str_repeat("x", 4 << 20); $this->self = $this; } } class Named extends Goods { function __toString() { echo "[asked]"; return "x"; } }');
        $data = 'static function numbers() { return array_map(fn($i) => [$i], range(1, 20)); } #[PHPUnit\Framework\Attributes\DataProvider("numbers")] function testNumber($i)';
        $I->writeTest('PlainTest', "private \$goods; protected function setUp(): void { \$this->goods = new Goods(); } $data " . Codecept::PASS);
        $I->writeProjectFile('tests/Unit/CaseTest.php', "<?php class CaseTest extends Codeception\\Test\\Unit { protected UnitTester \$tester; $data { \$this->goods = new Goods(); \$this->tester->take(\$this->goods, []); } }");
        $I->writeProjectFile('tests/Unit/ShopCest.php', '<?php class ShopCest { protected function numbers() { return array_map(fn($i) => [$i], range(1, 20)); } #[Codeception\Attribute\DataProvider("numbers")] function a(UnitTester $I) { $goods = new Goods(); $I->take($goods, ["one" => $goods, "two" => new Named()]); $I->execute(fn() => $goods); } }');
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->seeInOutput('OK (60 tests, 60 assertions)');
        $I->dontSeeInOutput('[asked]');
    }

    public function describesFreedTestsAsBefore(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nextensions: {enabled: [Summary]}\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [Asserts]}}}");
        $I->writeProjectFile('classes.php', <<<'PHP'
            <?php class Summary extends Codeception\Extension {
                static array $events = ['test.end' => 'keep', 'suite.after' => 'compare'];
                private $texts = [];
                private function describe($test) {
                    $steps = array_map(fn($step) => [$step->getHtml(), $step->getPhpCode(50), (string) $step, (string) $step->getMetaStep()], $test->getScenario()?->getSteps() ?? []);
                    $case = $test instanceof Codeception\Test\TestCaseWrapper ? $test->getTestCase() : null;
                    return [$test->getSignature(), $test->toString(), $test->getReportFields(), $steps, $case?->nameWithDataSet(), $case?->status()->asString(), $case?->numberOfAssertionsPerformed()];
                }
                function keep($event) { $this->texts[spl_object_id($event->getTest())] = $this->describe($event->getTest()); }
                function compare($event) { foreach ($event->getSuite()->getTests() as $test) { echo $this->texts[spl_object_id($test)] === $this->describe($test) ? '[same]' : '[different]'; } }
            }
            class Page { function __construct(private UnitTester $I) {} function opens(array $data) { $this->I->assertSame($data, $data); } }
            PHP);
        $I->writeTest('PlainTest', 'function testA() { $this->assertTrue(true); return new ArrayObject([5]); } #[PHPUnit\Framework\Attributes\Depends("testA")] function testB($result) { $this->assertSame(5, $result[0]); } #[PHPUnit\Framework\Attributes\TestWith(["x"])] function testC($x) { $this->assertSame("x", $x); }');
        $I->writeProjectFile('tests/Unit/CaseTest.php', '<?php class CaseTest extends Codeception\Test\Unit { protected UnitTester $tester; function testA() { $this->tester->assertSame($this, $this); $this->tester->assertTrue(true); } }');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a(UnitTester $I, Page $page) { $page->opens(["list" => [new ArrayObject(), 1.0, new Codeception\Step\Argument\PasswordArgument("secret")]]); $I->execute(fn() => 5); } function fails(UnitTester $I) { $I->assertSame($I, 5); } }');
        $I->runCodecept('run');
        $I->seeInOutput(str_repeat('[same]', 6));
        $I->dontSeeInOutput('[different]');
        $I->seeInOutput('Tests: 6, Assertions: 7, Failures: 1.');
    }

    public function goesOnWhenADestructorBreaks(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {}}");
        $I->writeProjectFile('classes.php', '<?php class Connection { function __destruct() { unlink("missing"); echo "[closed]"; } } class Broken { function __destruct() { throw new Exception("lost"); } }');
        foreach (['Connection', 'Broken'] as $class) {
            $I->writeTest('ATest', "private \$resource; protected function setUp(): void { \$this->resource = new $class(); } function testA() " . Codecept::PASS . ' function testB() ' . Codecept::PASS);
            $I->runCodecept('run');
            $I->seeInOutput('✔ ATest: B');
            $class === 'Broken' ? $I->seeInOutput('[Exception] lost') : $I->assertSame(2, substr_count($I->grabOutput(), '[closed]'));
            $class === 'Broken' ? $I->seeFailure() : $I->seeSuccess();
        }
    }

    public function reportsDeprecationsWithTheBridgeOfSymfony(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {bootstrap: ../bridge.php}}');
        $I->writeProjectFile('tests/bridge.php', <<<'PHP'
            <?php
            namespace Symfony\Component\ErrorHandler { class ErrorHandler { function handleError() { return true; } } }
            namespace Symfony\Bridge\PhpUnit { class DeprecationErrorHandler { static function register($mode) {
                if (set_error_handler(static function ($level, $message) { file_put_contents("bridged", $message); return true; }) !== null) { restore_error_handler(); }
            } } }
            namespace { set_error_handler([new Symfony\Component\ErrorHandler\ErrorHandler(), 'handleError']); }
            PHP);
        $I->writeTest('ATest', 'function testA() { trigger_error("old", E_USER_DEPRECATED); $this->assertTrue(true); }');
        $I->runCodecept('run');
        $I->assertSame('old', $I->grabProjectFile('bridged'));
    }

    public function explainsUselessTests(CliTester $I): void
    {
        $I->amInAProject("settings: {report_useless_tests: true}\nsuites: {Unit: {}}");
        $I->writeTest('IdleTest', 'function testA() {} function testB() { $this->expectNotToPerformAssertions(); } function testC() { $this->expectNotToPerformAssertions(); ' . substr(Codecept::PASS, 1) . ' #[C\Skip] function testD() {} #[C\Incomplete] function testE() { $this->fail(); }');
        $I->runCodecept('run', '--html');
        $texts = [
            '✔ IdleTest: B', 'S IdleTest: D',
            "There were 2 useless tests:\n1) IdleTest: A\n Test  tests/Unit/IdleTest.php:testA\nThis test did not perform any assertions",
            "2) IdleTest: C\n Test  tests/Unit/IdleTest.php:testC\nThis test indicates it does not perform assertions but 1 assertions were performed",
            "OK, but incomplete, skipped, or useless tests!\nTests: 5, Assertions: 1, Skipped: 1, Incomplete: 1, Useless: 2.\nrun with `-v` to get more info",
        ];
        foreach ($texts as $text) {
            $I->seeInOutput($text);
        }
        $I->assertStringContainsString('Useless scenarios:', $I->grabProjectFile('out/report.html'));
    }

    public function showsStepsUpToEachConditionalFailure(CliTester $I): void
    {
        $I->writeProjectFile('tests/Steps/SoftCest.php', "<?php class SoftCest { function fails(Support\StepsTester \$I) {\n\$I->canSeeTitle('First');\n\$I->seeTitle('Home');\n} }");
        $I->writeProjectFile('tests/Steps/SoftTest.php', '<?php class SoftTest extends Codeception\Test\Unit { function testGoesOn() { $this->tester->canSeeTitle("Second"); $this->tester->canSeeTitle("Third"); } }');
        $I->runCodecept('run', 'Steps', '--filter', 'Soft', '--no-ansi');
        $texts = [
            'x SoftCest: Fails [F] (', 'x SoftTest: Goes on 2x[F] (',
            "Scenario Steps:\n\n 1. \$I->canSeeTitle(\"First\") at tests/Steps/SoftCest.php:2\n\n",
            "Scenario Steps:\n\n 2. \$I->canSeeTitle(\"Third\") at tests/Steps/SoftTest.php:1\n 1. \$I->canSeeTitle(\"Second\")",
        ];
        foreach ($texts as $text) {
            $I->seeInOutput($text);
        }
    }

    public function colorsTheOutput(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'BrokenCest:passes', '--colors', '-o', 'settings: colors: false');
        $I->seeInOutput("\e[35;1mBrokenCest:\e[39;22m Passes");
        $I->runCodecept('run', 'Unit', 'BrokenCest:passes', '--no-ansi');
        $I->seeInOutput('+ BrokenCest: Passes');
    }

    public function convertsWarningsOfPhp(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() { $this->assertSame("", [] . ""); }');
        $I->runCodecept('run');
        $I->seeInOutput('[Codeception\Exception\Warning] Array to string conversion at ');
    }

    public function writesReportsLikePhpunit(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'CalculatorTest', '--phpunit-xml', '-o', 'settings: strict_xml: true');
        $I->seeInOutput('- PHPUNIT XML report generated in file://');
        $suite = simplexml_load_string($I->grabProjectFile('tests/_output/phpunit-report.xml'))->testsuite->testsuite;
        $I->assertStringEndsWith('tests/Unit/CalculatorTest.php', strtr((string) $suite['file'], '\\', '/'));
        $I->assertSame(['adds with data set #0', 'adds with data set #1', 'adds with data set "large"'], array_map(static fn($case) => (string) $case['name'], $suite->xpath('testcase')));
        $I->runCodecept('run', 'Unit', 'BrokenCest:passes', '--phpunit-xml', '-o', 'settings: strict_xml: true');
        $I->assertStringNotContainsString('feature="', $I->grabProjectFile('tests/_output/phpunit-report.xml'));
    }

    #[Examples('ACest', 'class ACest { #[Codeception\Attribute\DataProvider("rows")] function a() {} protected function rows() { throw new Exception("no rows"); } }')]
    #[Examples('ATest', 'class ATest extends Codeception\Test\Unit { /** @dataProvider rows */ function testA($x) {} static function rows() { throw new Exception("no rows"); } }')]
    public function stopsWhenADataProviderBreaks(CliTester $I, Example $example): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile("tests/Unit/$example[0].php", "<?php $example[1]");
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('no rows');
        $I->dontSeeInOutput('Exception trace:');
        $I->dontSeeInOutput('Tests: ');
        $I->runCodecept('run', '-v');
        $I->seeInOutput('Exception trace:');
        $I->seeInOutput('[Exception] no rows');
    }

    public function reportsAssertionsOfTestsThatPromiseNone(CliTester $I): void
    {
        $I->amInAProject("settings: {report_useless_tests: true}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', '#[PHPUnit\Framework\Attributes\DoesNotPerformAssertions] function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeInOutput('but 1 assertions were performed');
    }

    public function writesTheWholeStoryIntoReports(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { #[Codeception\Attribute\Skip("Later")] function a() {} function b() { throw new Exception("smile 😀"); } function _after() { throw new Exception("clean up"); } }');
        $I->runCodecept('run', '--xml', '--html');
        $suite = simplexml_load_string($I->grabProjectFile('out/report.xml'))->testsuite;
        $I->assertSame("ACest::a\nLater", (string) $suite->testcase[0]->skipped);
        $I->assertStringContainsString('smile 😀', (string) $suite->testcase[1]->error[0]);
        $I->assertStringContainsString('Exception: clean up', $I->grabProjectFile('out/report.html'));
    }

    public function showsADiffOnlyIfThereIsOne(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() { $this->assertEquals(1, 2); }');
        $I->runCodecept('run');
        $I->seeInOutput(" Fail  Failed asserting that 2 matches expected 1.\n#1  ");
        $I->dontSeeInOutput('- Expected | + Actual');
    }

    public function leavesOutTheResultOfAnAbortedRun(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nextensions: {enabled: [Fails]}\nsuites: {Unit: {}}");
        $I->writeProjectFile('classes.php', '<?php class Fails extends Codeception\Extension { static $events = ["test.end" => "end"]; function end() { throw new Exception("listener"); } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '--ext', 'DotReporter');
        $I->seeFailure();
        $I->seeInOutput('[Exception] listener');
        $I->dontSeeInOutput('OK (');
    }

    public function blamesOnlyFatalErrorsForAnExit(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() { @file_get_contents("/nope"); exit(0); }');
        $I->runCodecept('run');
        $I->seeExitCode(125);
        $I->seeInOutput('COMMAND DID NOT FINISH PROPERLY');
        $I->dontSeeInOutput('/nope');
    }
}

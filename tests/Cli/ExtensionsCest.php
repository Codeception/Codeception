<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Codeception\Extension\RunFailed;
use Tests\Support\CliTester;
use Tests\Support\Helper\Codecept;

final class ExtensionsCest
{
    private const float SECONDS_TO_START = PHP_OS_FAMILY === 'Windows' ? 3 : 0.5;

    private function enable(CliTester $I, string $suite, string $extension): void
    {
        $I->writeProjectFile("tests/$suite.suite.yml", $I->grabProjectFile("tests/$suite.suite.yml") . "extensions:\n    enabled:\n        - $extension\n");
    }

    public function printsDots(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', '--ext', 'DotReporter');
        $I->seeFailure();
        $I->assertMatchesRegularExpression('~\nFESSI\.{5}\n.*\nTime: \d\d:\d\d\.\d{3}, Memory: \d+\.\d+ MB\n~s', $I->grabOutput());
        $I->dontSeeInOutput('BrokenCest: Passes');
        $I->seeInOutput('[LogicException] Broken');
    }

    public function printsWithTheSampleReporter(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'CalculatorTest', '--ext', 'SimpleReporter');
        $I->seeSuccess();
        $I->seeInOutput('[+] CalculatorTest:adds');
        $I->dontSeeInOutput('✔');
    }

    public function showsOnlySuitesWhenSilent(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'CalculatorTest', '--silent');
        $I->seeInOutput('Unit Tests (3)');
        $I->seeInOutput('OK (3 tests');
        $I->dontSeeInOutput('Adds');
    }

    public function runsProcessesBeforeTests(CliTester $I): void
    {
        $this->enable($I, 'Unit', "Codeception\\Extension\\RunBefore:\n            - echo one>> order.txt\n            -\n                - delay\n                - echo two>> order.txt");
        $I->haveProgram('delay', 'usleep(200_000);');
        $I->runCodecept('run', 'Unit', 'CalculatorTest');
        $I->seeSuccess();
        $I->assertSame(['one', 'two'], preg_split('~\s+~', trim($I->grabProjectFile('order.txt'))));
    }

    public function passesTheVariablesOfParamsToProcesses(CliTester $I): void
    {
        $I->amInAProject("params: [test.env, more.yml]\nsuites: {Unit: {extensions: {enabled: [{Codeception\\Extension\\RunBefore: [show before]}, {Codeception\\Extension\\RunProcess: {0: show process, sleep: " . self::SECONDS_TO_START . '}}]}}}');
        $I->writeProjectFile('test.env', "DB_NAME=testdb\nDB_PASSWORD=\nDB_HOST=ignored");
        $I->writeProjectFile('more.yml', 'DB_PORT: 1');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a() {} }');
        $I->haveVariable('DB_HOST', 'real');
        $I->haveProgram('show', 'file_put_contents("$argv[1].json", json_encode(array_map(getenv(...), ["DB_NAME", "DB_PASSWORD", "DB_HOST", "DB_PORT", "SYMFONY_DOTENV_VARS"])));');
        $I->runCodecept('run');
        $I->seeSuccess();
        foreach (['before', 'process'] as $file) {
            $I->assertSame('["testdb","","real",false,false]', $I->grabProjectFile("$file.json"), $file);
        }
    }

    public function reportsProcessesThatFail(CliTester $I): void
    {
        $this->enable($I, 'Unit', "Codeception\\Extension\\RunBefore:\n            - echo why&& exit 3");
        $I->runCodecept('run', 'Unit', 'CalculatorTest');
        $I->seeFailure();
        $I->seeInOutput('exit code 3');
        $I->seeInOutput("exit 3\nwhy");
    }

    public function keepsProcessesDuringASuite(CliTester $I): void
    {
        $I->writeProjectFile('index.php', '<?php echo 42;');
        $this->enable($I, 'Web', "Codeception\\Extension\\RunProcess:\n            0: '" . PHP_BINARY . " -S 127.0.0.1:{$I->grabPort()} index.php'\n            sleep: " . self::SECONDS_TO_START);
        $I->runCodecept('run', 'Web');
        $I->seeSuccess();
        $I->assertFalse(@fsockopen('127.0.0.1', $I->grabPort()), 'The server should be stopped');
    }

    public function runsAnyKindOfProcess(CliTester $I): void
    {
        $server = PHP_BINARY . " -S 127.0.0.1:{$I->grabPort()}";
        $seconds = self::SECONDS_TO_START;
        [$shell, $finished] = PHP_OS_FAMILY === 'Windows' ? ['echo value> env.txt', 'ver'] : ["NAME=value sh -c 'echo \$NAME > env.txt'", 'true'];
        $configuration = $I->grabProjectFile('codeception.yml');
        $I->writeProjectFile('codeception.yml', $configuration . <<<YAML

            extensions:
                enabled:
                    - Codeception\Extension\RunProcess:
                        0: $shell
                        1: cd src && $server
                        2: '$finished'
                        3: ~
                        sleep: $seconds
            YAML);
        $I->runCodecept('run', 'Unit,Steps', '--filter', 'CalculatorTest|triesAndRetries', '-vv');
        $I->seeSuccess();
        foreach (['[RunProcess] Starting cd src', '[RunProcess] Stopping cd src'] as $text) {
            $I->assertSame(2, substr_count($I->grabOutput(), $text), 'once for each suite');
        }
        $I->dontSeeInOutput("Stopping $finished");
        $I->assertSame('value', trim($I->grabProjectFile('env.txt')));
        $I->assertFalse(@fsockopen('127.0.0.1', $I->grabPort()), 'The server should be stopped');

        $I->writeProjectFile('codeception.yml', "$configuration\nextensions: {enabled: [{Codeception\\Extension\\RunProcess: {0: echo why&& exit 4, sleep: $seconds}}]}");
        $I->runCodecept('run', 'Unit', 'CalculatorTest');
        $I->seeSuccess();
        $I->seeInOutput("Process terminated: echo why&& exit 4\n  why\n");
        $I->dontSeeInOutput('Development Server');
    }

    public function logsWithMonolog(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'BrokenCest', '--ext', 'Logger');
        $log = $I->grabProjectFile('tests/_output/Unit-' . date('Y-m-d') . '.log');
        $I->assertStringContainsString('I assert same 4,3', $log);
        $I->assertStringContainsString('ALERT: Broken', $log);
        $I->assertMatchesRegularExpression('~:dependsOnFailure\.INFO: # Skipped #~', $log);
        $I->assertStringContainsString('Suite Unit started', $I->grabProjectFile('tests/_output/codeception-' . date('Y-m-d') . '.log'));
    }

    public function recordsFailedTests(CliTester $I): void
    {
        $I->writeProjectFile('tests/Steps/RecordCest.php', '<?php class RecordCest {
            /** @skipRecording retry* */
            function fails(\Support\StepsTester $I) { $I->clickSlowButton(1); $I->clickOther(); $I->seeTitle("Home"); $I->seeTitle("Other"); }
            function passes(\Support\StepsTester $I) { $I->seeTitle("Home"); }
        }');
        $this->enable($I, 'Steps', "Codeception\\Extension\\Recorder:\n            module: Support\\Helper\\Site\n            ignore_steps: [click*]");
        $I->runCodecept('run', 'Steps', 'RecordCest');
        $records = $I->grabProjectFiles('tests/_output/record_*/');
        $I->assertCount(1, $records);
        $I->assertCount(2, glob("$records[0]/*.png"));
        $html = file_get_contents("$records[0]/index.html");
        $I->assertStringContainsString('I see title &quot;Other&quot;', $html);
        $I->assertStringNotContainsString('slow button', $html);
        $I->assertStringContainsString(basename($records[0]), $I->grabProjectFile('tests/_output/records.html'));

        $I->runCodecept('run', 'Steps', 'RecordCest', '-o', 'extensions: config: Codeception\Extension\Recorder: delete_orphaned: true');
        $I->assertCount(1, $I->grabProjectFiles('tests/_output/record_*/'));
    }

    public function forgetsFailedTestsThatWereDeleted(CliTester $I): void
    {
        $I->writeProjectFile('tests/_output/failed', "tests/Unit/GoneCest.php:<fg=nope>\ntests/Unit/CalculatorTest.php:adds");
        $I->runCodecept('run', 'Unit', '-g', 'failed', '-e', 'RunFailed');
        $I->seeSuccess();
        $I->seeInOutput('OK (3 tests');
        $I->seeInOutput('[RunFailed] Removed deleted test from failed group: tests/Unit/GoneCest.php:<fg=nope>');
    }

    public function namesTheGroupOfFailedTests(CliTester $I): void
    {
        $override = 'extensions: config: Codeception\Extension\RunFailed: fail-group: again';
        $I->runCodecept('run', 'Unit', '-e', RunFailed::class, '-o', $override);
        $I->grabProjectFile('tests/_output/again');
        $I->runCodecept('run', 'Unit', '-g', 'again', '-e', RunFailed::class, '-o', $override);
        $I->seeInOutput('Tests: 2,');
    }

    public function recordsEachExampleAndTellsWhatWentWrong(CliTester $I): void
    {
        $I->writeProjectFile('tests/Steps/ManyCest.php', <<<'PHP'
            <?php
            use Codeception\Attribute\Examples;
            use Support\StepsTester;
            class ManyCest {
                #[Examples('a/b'), Examples('a b')] public function shows(StepsTester $I, Codeception\Example $e) { $I->seeTitle('Home'); }
                /** @skipRecording OPENS */ public function hides(StepsTester $I, Support\Sample $page) { $page->opens($I); $I->seeTitle('Home'); }
                #[Codeception\Attribute\DataProvider('rows')] public function many(StepsTester $I) { $I->seeTitle('Home'); }
                protected function rows() { return ['a_b' => [1], 'a b' => [1], 'a/b' => [1], str_repeat('long ', 100) => [1]]; }
                public function breaks() { throw new Exception('early'); }
            }
            PHP);
        $I->writeProjectFile('tests/Support/Sample.php', '<?php namespace Support; class Sample { public function opens($I) { $I->assertTrue(true); } }');
        $this->enable($I, 'Steps', "Codeception\\Extension\\Recorder:\n            module: Support\\Helper\\Site\n            delete_successful: false");
        $I->runCodecept('run', 'Steps', 'ManyCest');
        $index = $I->grabProjectFile('tests/_output/records.html');
        foreach (['<h2>Steps</h2>', '<h3>ManyCest.php</h3>', 'shows | &quot;a/b&quot;</a>', 'shows | &quot;a b&quot;</a>', 'hides</a>', 'breaks</a>'] as $text) {
            $I->assertStringContainsString($text, $index);
        }
        $I->assertCount(3, $I->grabProjectFiles('tests/_output/record_*_ManyCest.php_many_a_b*/index.html'));
        $I->assertCount(1, $I->grabProjectFiles('tests/_output/record_*_ManyCest.php_many_long_*/index.html'));
        $page = static function (string $test) use ($I, $index): string {
            preg_match("~href=\"(record_\w+_ManyCest\.php_$test/index\.html)\"~", $index, $match);
            return $I->grabProjectFile("tests/_output/$match[1]");
        };
        $I->assertStringContainsString('1 / 1', $page('shows_0'));
        $I->assertStringContainsString('1 / 1', $page('shows_1'));
        $I->assertStringNotContainsString('I assert true', $page('hides'));
        $I->assertStringContainsString('An unexpected error occurred prior to the first step', $page('breaks'));
    }

    public function printsEveryKindOfResult(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/KindsCest.php', '<?php class KindsCest { function a() {} function b() { throw new Exception(); } function c() { PHPUnit\Framework\Assert::fail(); } #[Codeception\Attribute\Skip] function d() {} #[Codeception\Attribute\Incomplete] function e() {} }');
        $I->runCodecept('run', 'Unit', 'KindsCest', '--ext', 'DotReporter', '-o', 'settings: report_useless_tests: true');
        $I->seeInOutput('UEFSI');
        $I->runCodecept('run', 'Unit', 'KindsCest', '--ext', 'SimpleReporter', '-o', 'settings: report_useless_tests: true');
        foreach (['[U] KindsCest:a', '[E] KindsCest:b', '[-] KindsCest:c', '[S] KindsCest:d', '[I] KindsCest:e'] as $text) {
            $I->seeInOutput($text);
        }
        $I->writeProjectFile('tests/Unit/tags.feature', "Feature: Tags\n Scenario: shows <fg=nope>\n");
        $I->runCodecept('run', 'Unit', 'tags.feature', '--ext', 'SimpleReporter');
        $I->seeInOutput('tags:shows <fg=nope>');
        $I->runCodecept('run', 'Unit', 'KindsCest', '--ext', 'Logger', '-o', 'settings: report_useless_tests: true');
        $I->assertStringContainsString('# Useless # This test did not perform any assertions', $I->grabProjectFile('tests/_output/Unit-' . date('Y-m-d') . '.log'));
    }

    public function tellsWhyTheRecorderCannotWork(CliTester $I): void
    {
        $this->enable($I, 'Unit', "Codeception\\Extension\\Recorder:\n            module: WebDriver");
        $I->runCodecept('run', 'Unit', 'CalculatorTest');
        $I->seeSuccess();
        $I->seeInOutput('module WebDriver is not available');
    }

    public function givesExtensionsAccessToTheRun(CliTester $I): void
    {
        $I->writeProjectFile('tests/extension.php', <<<'PHP'
            <?php
            class Curious extends Codeception\Extension {
                public static $events = ['suite.before' => 'before', 'step.after' => 'step', 'suite.after' => 'after'];
                public function before($e) { $this->writeln(implode(' ', array_map('codecept_relative_path', [$this->getRootDir() . 'x', $this->getTestsDir(), $this->getDataDir(), $this->getLogDir()]))); $this->writeln($this->getGlobalConfig()['support_namespace'] . ' ' . implode(',', $this->getCurrentModuleNames()) . ' ' . $e->getSuite()->getBaseName() . ' ' . $this->getModule('Asserts')::class); }
                public function step($e) { $this->writeln('step of ' . $e->getTest()->getMetadata()->getName()); }
                public function after($e) { $this->writeln('passed: ' . $e->getResult()->successfulCount()); }
            }
            class Shop extends Codeception\GroupObject {
                public static $group = 'listed';
                public function _before(Codeception\Event\TestEvent $e) { parent::_before($e); parent::_after($e); $this->writeln('[group]'); }
            }
            PHP);
        $I->writeProjectFile('codeception.yml', $I->grabProjectFile('codeception.yml') . "\nextensions: {enabled: [Curious, Shop]}\nsettings: {bootstrap: extension.php}\n");
        $I->writeProjectFile('codeception.yml', str_replace('../src/Calculator.php', 'both.php', $I->grabProjectFile('codeception.yml')));
        $I->writeProjectFile('tests/both.php', '<?php require_once __DIR__ . "/../src/Calculator.php"; require_once __DIR__ . "/extension.php";');
        $I->runCodecept('run', 'Unit', 'CalculatorTest');
        $I->seeSuccess();
        foreach (['x tests/ tests/_data/ tests/_output/', 'Support Asserts Unit Codeception\Module\Asserts', 'passed: 3', 'step of adds', '[group]'] as $text) {
            $I->seeInOutput($text);
        }
    }

    private function seeEndedChild(CliTester $I): void
    {
        extension_loaded('posix') || throw new \PHPUnit\Framework\SkippedWithMessageException('Needs the extension posix');
        $pid = (int) $I->grabProjectFile('pid');
        for ($start = microtime(true); posix_kill($pid, 0) && microtime(true) - $start < 5;) {
            usleep(10_000);
        }
        $I->assertFalse(posix_kill($pid, 0));
    }

    public function endsWholeCommandsWithoutPkill(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {extensions: {enabled: [{Codeception\\Extension\\RunProcess: {0: "cd . && php child.php", sleep: 0.5}}]}}}');
        $I->haveProgram('pkill', 'exit(127);');
        $I->writeProjectFile('child.php', '<?php file_put_contents("pid", getmypid()); sleep(20);');
        $I->writeTest('ATest', 'function testA() { $this->assertTrue(true); }');
        $I->runCodecept('run');
        $I->seeSuccess();
        $this->seeEndedChild($I);
    }

    public function measuresTheTimeWithTheSampleReporter(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() { usleep(50_000); $this->assertTrue(true); }');
        $I->runCodecept('run', '--ext', 'SimpleReporter');
        $I->assertMatchesRegularExpression('~Time: (?!00:00\.00)\d~', $I->grabOutput());
    }

    public function keepsRecordsOfTestsApart(CliTester $I): void
    {
        $I->writeProjectFile('tests/Steps/ATest.php', '<?php class ATest extends PHPUnit\Framework\TestCase { static function tearDownAfterClass(): void { throw new Exception(); } function testA() { $this->fail(); } }');
        $I->writeProjectFile('tests/Steps/BTest.php', '<?php class BTest extends PHPUnit\Framework\TestCase { static function setUpBeforeClass(): void { throw new Exception(); } function testB() {} }');
        foreach (['x', 'y'] as $directory) {
            $I->writeProjectFile("tests/Steps/$directory/SameCest.php", "<?php namespace $directory; class SameCest { function test(\Support\StepsTester \$I) { \$I->seeTitle('$directory'); } }");
        }
        $this->enable($I, 'Steps', "Codeception\\Extension\\Recorder:\n            module: Support\\Helper\\Site");
        $I->runCodecept('run', 'Steps');
        $I->assertCount(1, $I->grabProjectFiles('tests/_output/record_*_ATest.php_testA'));
        $I->assertCount(1, $I->grabProjectFiles('tests/_output/record_*_BTest.php_testB'));
        $I->assertCount(2, $I->grabProjectFiles('tests/_output/record_*_SameCest.php_test*'));
    }

    #[Examples('', 32)]
    #[Examples('-v', 64)]
    #[Examples('-vv', 128)]
    #[Examples('-vvv', 256)]
    public function tellsExtensionsHowVerboseTheyMayBe(CliTester $I, Example $example): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nextensions: {enabled: [Asks]}\nsuites: {Unit: {}}");
        $I->writeProjectFile('classes.php', '<?php class Asks extends Codeception\Extension { static $events = ["suite.before" => "ask"]; function ask() { echo "[{$this->options["verbosity"]}]"; } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', ...array_filter([$example[0]]));
        $I->seeInOutput("[$example[1]]");
    }

    public function configuresExtensionsForAnEnvironment(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {extensions: {enabled: [{Shows: {one: suite, two: suite}}]}, env: {black: {extensions: {config: {Shows: {one: black}}}}}}}');
        $I->writeProjectFile('Shows.php', '<?php class Shows extends Codeception\Extension { function _initialize(): void { echo json_encode($this->config); } }');
        $I->willAutoload('Shows', 'Shows.php');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '--env', 'black');
        $I->seeInOutput('{"one":"black","two":"suite"}');
    }

    public function registersEachExtensionOnce(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nextensions: {enabled: [Counts, Counts]}\nsuites: {Unit: {extensions: {enabled: [Counts]}}}");
        $I->writeProjectFile('classes.php', '<?php class Counts extends Codeception\Extension { static $events = ["test.after" => "count"]; function count() { echo "[counted]"; } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->assertSame(1, substr_count($I->grabOutput(), '[counted]'));
    }

    public function remembersFailedTestsWhenNoneWasRun(CliTester $I): void
    {
        $I->amInAProject("extensions: {enabled: [RunFailed]}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testA() { $this->fail(); }');
        $I->runCodecept('run');
        $I->runCodecept('run', '-g', 'nothing');
        $I->grabProjectFile('out/failed');
    }

    public function tellsExtensionsAboutTheConsole(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nextensions: {enabled: [Asks]}\nsuites: {Unit: {}}");
        $I->writeProjectFile('classes.php', '<?php class Asks extends Codeception\Extension { static $events = ["suite.before" => "ask"]; function ask() { echo json_encode([$this->options["debug"], $this->options["interactive"]]); } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '--debug', '--no-interaction');
        $I->seeInOutput('[true,false]');
    }

    public function tellsExtensionsWhichOptionsAreUsed(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsettings: {steps: false, xml: a.xml, excludeGroups: [slow]}\nextensions: {enabled: [Asks]}\nsuites: {Unit: {}}");
        $I->writeProjectFile('classes.php', '<?php class Asks extends Codeception\Extension { static $events = ["suite.before" => "ask"]; function ask() { echo json_encode(array_map(fn($name) => $this->options[$name], ["steps", "html", "xml", "excludeGroups"])); } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '--steps', '--html');
        $I->seeInOutput('[true,"report.html",false,["slow"]]');
    }

    public function wrapsLinesOfDots(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', '/** @dataProvider sets */ function testA($x) { $this->assertTrue(true); } static function sets() { return array_fill(0, 71, [1]); }');
        $I->runCodecept('run', '--ext', 'DotReporter');
        $I->seeInOutput("\n" . str_repeat('.', 70) . "\n.\n");
    }

    public function recordsAllSuitesOfARun(CliTester $I): void
    {
        $recorder = '{Codeception\Extension\Recorder: {module: \Camera, delete_successful: false, delete_orphaned: true}}';
        $suites = array_map(static fn(string $name) => "$name: {actor: UnitTester, modules: {enabled: [\\Camera]}, extensions: {enabled: [$recorder]}}", ['One', 'Two']);
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {" . implode(', ', $suites) . '}');
        $I->writeProjectFile('classes.php', '<?php class Camera extends Codeception\Module implements Codeception\Lib\Interfaces\ScreenshotSaver { function _saveScreenshot($file) { str_contains($file, "Two") ? throw new Exception("no <fg=nope>display</>") : file_put_contents($file, "png"); } function seeIt() {} }');
        foreach (['One', 'Two'] as $suite) {
            $I->writeProjectFile("tests/$suite/{$suite}Cest.php", "<?php class {$suite}Cest { function test(UnitTester \$I) { \$I->seeIt(); } }");
        }
        $I->runCodecept('run');
        $I->seeInOutput('(no <fg=nope>display</>)');
        $I->assertCount(2, $I->grabProjectFiles('out/record_*'));
        $I->assertMatchesRegularExpression('~OneCest.*TwoCest~s', $I->grabProjectFile('out/records.html'));
    }

    public function letsReportersOfVersion5PrintInEachSuite(CliTester $I): void
    {
        $reporter = '{extensions: {enabled: [Prints]}}';
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {One: $reporter, Two: $reporter}");
        $I->writeProjectFile('classes.php', '<?php class Prints extends Codeception\Extension { static $events = ["suite.after" => "after"]; function _initialize(): void { $this->_reconfigure(["settings" => ["silent" => true]]); } function after($e) { $this->writeln("done {$e->getSuite()->getName()}"); } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS, 'One');
        $I->writeTest('BTest', 'function testB() ' . Codecept::PASS, 'Two');
        $I->runCodecept('run');
        $I->seeInOutput('done One');
        $I->seeInOutput('done Two');
    }

    public function stopsProcessesAfterAFatalError(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {extensions: {enabled: [{Codeception\\Extension\\RunProcess: {0: php child.php, sleep: 0.5}}]}}}');
        $I->writeProjectFile('child.php', '<?php file_put_contents("pid", getmypid()); sleep(20);');
        $I->writeTest('ATest', 'function testA() { eval("class Broken implements Countable {}"); }');
        $I->runCodecept('run');
        $I->seeExitCode(125);
        $this->seeEndedChild($I);
    }
}

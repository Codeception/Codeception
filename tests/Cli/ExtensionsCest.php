<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Group;
use Tests\Support\CliTester;

#[Group('server')]
final class ExtensionsCest
{
    private function enable(CliTester $I, string $suite, string $extension): void
    {
        $I->writeProjectFile("tests/$suite.suite.yml", $I->grabProjectFile("tests/$suite.suite.yml") . "extensions:\n    enabled:\n        - $extension\n");
    }

    public function printsDots(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', '--ext', 'DotReporter');
        $I->seeFailure();
        $I->seeInOutput("\nFESSI.....\n");
        $I->dontSeeInOutput('BrokenCest: Passes');
        $I->seeInOutput('[LogicException] Broken');
    }

    public function printsWithTheSampleReporter(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'CalculatorTest', '--ext', 'SimpleReporter');
        $I->seeSuccess();
        $I->seeInOutput('[+] CalculatorTest:adds');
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
        $this->enable($I, 'Unit', "Codeception\\Extension\\RunBefore:\n            - echo one >> order.txt\n            -\n                - sleep 0.2\n                - echo two >> order.txt");
        $I->runCodecept('run', 'Unit', 'CalculatorTest');
        $I->seeSuccess();
        $I->assertSame("one\ntwo\n", $I->grabProjectFile('order.txt'));
    }

    public function reportsProcessesThatFail(CliTester $I): void
    {
        $this->enable($I, 'Unit', "Codeception\\Extension\\RunBefore:\n            - echo why; exit 3");
        $I->runCodecept('run', 'Unit', 'CalculatorTest');
        $I->seeFailure();
        $I->seeInOutput('exit code 3');
        $I->seeInOutput("exit 3\nwhy");
    }

    public function keepsProcessesDuringASuite(CliTester $I): void
    {
        $I->writeProjectFile('index.php', '<?php echo 42;');
        $this->enable($I, 'Web', "Codeception\\Extension\\RunProcess:\n            0: '" . PHP_BINARY . " -S 127.0.0.1:{$I->grabPort()} index.php'\n            sleep: 0.5");
        $I->runCodecept('run', 'Web');
        $I->seeSuccess();
        $I->assertFalse(@fsockopen('127.0.0.1', $I->grabPort()), 'The server should be stopped');
    }

    public function runsAnyKindOfProcess(CliTester $I): void
    {
        $server = PHP_BINARY . " -S 127.0.0.1:{$I->grabPort()}";
        $I->writeProjectFile('codeception.yml', <<<YAML
            support_namespace: Support
            extensions:
                enabled:
                    - Codeception\Extension\RunProcess:
                        0: NAME=value sh -c 'echo \$NAME > env.txt'
                        1: cd src && $server
                        2: 'true'
                        3: ~
                        sleep: 0.5
            YAML);
        $I->runCodecept('run', 'Unit,Steps', 'CalculatorTest', '-vv');
        $I->seeInOutput('[RunProcess] Starting cd src');
        $I->seeInOutput('[RunProcess] Stopping cd src');
        $I->dontSeeInOutput('Stopping true');
        $I->assertSame("value\n", $I->grabProjectFile('env.txt'));
        $I->assertFalse(@fsockopen('127.0.0.1', $I->grabPort()), 'The server should be stopped');

        $I->writeProjectFile('codeception.yml', "support_namespace: Support\nextensions: {enabled: [{Codeception\\Extension\\RunProcess: {0: exit 4, sleep: 0.1}}]}");
        $I->runCodecept('run', 'Unit', 'CalculatorTest');
        $I->seeFailure();
        $I->seeInOutput('Process terminated: exit 4');
    }

    public function logsWithMonolog(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'BrokenCest', '--ext', 'Logger');
        $log = $I->grabProjectFile('tests/_output/Unit-' . date('Y-m-d') . '.log');
        $I->assertStringContainsString('I assert same 4,3', $log);
        $I->assertStringContainsString('Broken', $log);
        $I->assertStringContainsString('Unit', $I->grabProjectFile('tests/_output/codeception-' . date('Y-m-d') . '.log'));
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
        $I->writeProjectFile('tests/_output/failed', "tests/Unit/GoneCest.php:test\ntests/Unit/CalculatorTest.php:adds");
        $I->runCodecept('run', 'Unit', '-g', 'failed', '-e', 'RunFailed');
        $I->seeSuccess();
        $I->seeInOutput('OK (3 tests');
    }

    public function namesTheGroupOfFailedTests(CliTester $I): void
    {
        $override = 'extensions: config: Codeception\Extension\RunFailed: fail-group: again';
        $I->runCodecept('run', 'Unit', '-e', 'Codeception\Extension\RunFailed', '-o', $override);
        $I->grabProjectFile('tests/_output/again');
        $I->runCodecept('run', 'Unit', '-g', 'again', '-e', 'Codeception\Extension\RunFailed', '-o', $override);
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
        $I->seeInOutput('REFSI');
        $I->runCodecept('run', 'Unit', 'KindsCest', '--ext', 'SimpleReporter');
        foreach (['[+] KindsCest', '[E] KindsCest', '[-] KindsCest'] as $text) {
            $I->seeInOutput($text);
        }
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
        foreach (['x tests/ tests/_data/ tests/_output/', 'Support Asserts Unit Codeception\Module\Asserts', 'passed: ', '[group]'] as $text) {
            $I->seeInOutput($text);
        }
    }

    #[Group('server')]
    public function endsWholeCommandsWithoutPkill(CliTester $I): void
    {
        $I->amInAProject("suites: {Unit: {extensions: {enabled: [{Codeception\\Extension\\RunProcess: {0: \"cd . && php child.php\", sleep: 0.5}}]}}}");
        $I->haveProgram('pkill', 'exit 127');
        $I->writeProjectFile('child.php', '<?php file_put_contents("pid", getmypid()); sleep(20);');
        $I->writeTest('ATest', 'function testA() { $this->assertTrue(true); }');
        $I->runCodecept('run');
        $I->seeSuccess();
        $pid = (int) $I->grabProjectFile('pid');
        for ($start = microtime(true); posix_kill($pid, 0) && microtime(true) - $start < 5;) {
            usleep(10_000);
        }
        $I->assertFalse(posix_kill($pid, 0));
    }
}

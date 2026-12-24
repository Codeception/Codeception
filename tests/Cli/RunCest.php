<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Tests\Support\CliTester;
use Tests\Support\Helper\Codecept;

final class RunCest
{
    public function reportsEveryKindOfResult(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit');
        $I->seeFailure();
        $I->seeInOutput('Failed asserting that 3 is identical to 4');
        $I->seeInOutput('[LogicException] Broken');
        $I->seeInOutput('Tests: 10, Assertions: 5, Errors: 1, Failures: 1, Skipped: 2, Incomplete: 1.');
    }

    #[Examples(['Unit', 'CalculatorTest'], 'OK (3 tests, 3 assertions)')]
    #[Examples(['Unit', 'CalculatorTest:adds#1'], 'OK (1 test, 1 assertion)')]
    #[Examples(['Unit', 'CalculatorTest:adds@large'], 'OK (1 test, 1 assertion)')]
    #[Examples(['tests/Unit/CalculatorTest.php:adds'], 'OK (3 tests, 3 assertions)')]
    #[Examples(['tests/Unit/CalculatorTest'], 'OK (3 tests, 3 assertions)')]
    #[Examples(['Unit', '--filter', 'adds'], 'OK (3 tests, 3 assertions)')]
    #[Examples(['Unit', '--filter', '/CalculatorTest:(adds|subtracts)$/'], 'OK (3 tests, 3 assertions)')]
    #[Examples(['Unit', '--grep', '~:passes$~'], 'OK (1 test, 1 assertion)')]
    #[Examples(['Unit', '--grep', 'calculatorTEST:Adds'], 'OK (3 tests, 3 assertions)')]
    #[Examples(['Unit', '-g', 'fast'], 'OK (1 test, 1 assertion)')]
    #[Examples(['Unit', '-g', 'listed'], 'OK (3 tests, 3 assertions)')]
    #[Examples(['Unit', '-g', 'broken', '-x', 'broken'], 'No tests executed')]
    #[Examples(['Unit', 'EnvironmentCest'], 'No tests executed')]
    #[Examples(['Unit', 'EnvironmentCest', '--env', 'staging'], 'OK (1 test, 1 assertion)')]
    #[Examples(['Unit', 'CalculatorTest', '--shard', '2/2'], 'OK (1 test, 1 assertion)')]
    public function selectsTests(CliTester $I, \Codeception\Example $example): void
    {
        $I->runCodecept('run', ...$example[0]);
        $I->seeSuccess();
        $I->seeInOutput($example[1]);
    }

    public function splitsShuffledTestsIntoShards(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/ManyTest.php', '<?php class ManyTest extends PHPUnit\Framework\TestCase { #[PHPUnit\Framework\Attributes\DataProvider("numbers")] function testNumber($n) { $this->assertIsInt($n); } static function numbers() { return array_map(fn($n) => [$n], range(1, 20)); } }');
        $tests = [];
        foreach (['1/3', '2/3', '3/3'] as $shard) {
            $I->runCodecept('run', 'Unit', 'ManyTest', '--shard', $shard, '-o', 'settings: shuffle: true');
            $I->seeInOutput("[Shard $shard]");
            preg_match_all('~#(\d+)~', $I->grabOutput(), $numbers);
            $tests = [...$tests, ...$numbers[1]];
        }
        sort($tests);
        $I->assertEquals(range(0, 19), $tests);
    }

    public function runsSuitesWithoutEnvironmentsAnyway(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('codeception.yml', "suites: {Plain: {path: .}, Browsers: {path: ., env: {chrome: ~, firefox: ~}}}");
        $I->writeProjectFile('tests/ATest.php', '<?php class ATest extends PHPUnit\Framework\TestCase { function testA() { $this->assertTrue(true); } }');
        $I->runCodecept('run', '--env', 'chrome', '--env', 'chrome', '--env', 'unknown');
        $I->seeSuccess();
        $I->seeInOutput('Plain Tests (1)');
        $I->seeInOutput('Browsers (chrome) Tests (1)');
        $I->seeInOutput('OK (2 tests, 2 assertions)');
    }

    public function drawsRandomDataFromTheSeed(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/RandomTest.php', '<?php class RandomTest extends PHPUnit\Framework\TestCase { #[PHPUnit\Framework\Attributes\DataProvider("numbers")] function testNumber($n) { $this->assertIsInt($n); } static function numbers() { return ["n" . mt_rand() => [1]]; } }');
        $names = [];
        foreach (['5', '5', '6'] as $seed) {
            $I->runCodecept('run', 'Unit', 'RandomTest', '--seed', $seed);
            preg_match('~"n(\d+)"~', $I->grabOutput(), $match);
            $names[] = $match[1];
        }
        $I->assertSame($names[0], $names[1]);
        $I->assertNotSame($names[0], $names[2]);
    }

    public function stopsAfterTheFirstFailure(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'BrokenCest', '-f');
        $I->seeFailure();
        $I->seeInOutput('Tests: 1,');
    }

    public function rerunsFailedTests(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', '-e', 'RunFailed');
        $I->assertSame("tests/Unit/BrokenCest.php:fails\ntests/Unit/BrokenCest.php:breaks", strtr($I->grabProjectFile('tests/_output/failed'), '\\', '/'));
        $I->runCodecept('run', 'Unit', '-g', 'failed', '-e', 'RunFailed');
        $I->seeInOutput('Tests: 2,');
    }

    public function noticesThatTheTestedCodeExits(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/ExitCest.php', '<?php class ExitCest { public function exits() { exit(0); } }');
        $I->runCodecept('run', 'Unit', 'ExitCest');
        $I->seeExitCode(125);
        $I->seeInOutput('COMMAND DID NOT FINISH PROPERLY');
        $I->runCodecept('run', 'Unit', 'ExitCest', '-q');
        $I->seeInOutput('COMMAND DID NOT FINISH PROPERLY');
    }

    public function writesReports(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', '--xml', 'own.xml', '--html=own.html', '--phpunit-xml=');
        $I->grabProjectFile('tests/_output/phpunit-report.xml');
        $xml = simplexml_load_string($I->grabProjectFile('tests/_output/own.xml'));
        $I->assertSame(['10', '1', '1'], array_map(strval(...), [$xml->testsuite['tests'], $xml->testsuite['errors'], $xml->testsuite['failures']]));
        $I->assertCount(10, $xml->xpath('//testcase'));
        $I->assertStringContainsString('I assert same <span', $I->grabProjectFile('tests/_output/own.html'));
    }

    public function explainsMistakes(CliTester $I): void
    {
        $I->runCodecept('run', 'Unknown');
        $I->seeFailure();
        $I->seeInOutput("Suite 'Unknown' could not be found");
        $I->runCodecept('run', '-o', 'nonsense', '-o', 'settings: shuffle: true');
        $I->seeFailure();
        $I->seeInOutput('--override should have config passed as "key: value"');
        $I->runCodecept('run', '--unknown');
        $I->seeFailure();
        $I->seeInOutput('The "--unknown" option does not exist');
    }

    public function findsTestsByPath(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/deep/InnerCest.php', '<?php class InnerCest { function a() {} function b() {} }');
        $commands = [
            [['tests/Unit/deep'], 2],
            [['tests/Unit/deep/InnerCest.php:a'], 1],
            [['Unit', 'deep'], 2],
            [['Unit', 'deep/InnerCest:b'], 1],
            [['tests/', '--skip', 'Web', '--skip', 'Features,Steps', '--filter', 'Inner'], 2],
            [[':b$', '--skip', 'Web'], 1],
            [['Unit,Steps', ':b$'], 1],
        ];
        foreach ($commands as [$arguments, $count]) {
            $I->runCodecept('run', ...$arguments);
            $I->seeInOutput($count === 1 ? 'OK (1 test,' : "OK ($count tests,");
        }
    }

    public function explainsWhatCannotBeRun(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/notes.txt', '');
        $commands = [
            'Shard must be given as N/TOTAL' => ['--shard', '3/2'],
            "doesn't belong to any suite" => ['src/Calculator.php'],
            'is not supported' => ['Unit', 'notes.txt'],
            'File or path not found' => ['Unit', 'MissingCest.php'],
            'missing.php can\'t be loaded' => ['Unit', '--bootstrap', 'missing.php'],
            'Class `Nobody` is not defined' => ['Unit', '--ext', 'Nobody'],
            "can't be used together" => ['Unit', 'CalculatorTest:adds', '--filter', 'x'],
        ];
        foreach ($commands as $message => $arguments) {
            $I->runCodecept('run', ...$arguments);
            $I->seeFailure();
            $I->seeInOutput($message);
        }
        $I->runCodecept('run', '*::Unit,shop::Unit');
        $I->seeExitCode(2);
        $I->seeInOutput('Wildcard options can not be combined');
        $I->amInAnEmptyProject();
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('Run `codecept bootstrap` to initialize a project');
    }

    public function warnsAboutTheConfiguration(CliTester $I): void
    {
        $I->writeProjectFile('codeception.yml', $I->grabProjectFile('codeception.yml') . "\nreporters: {report: Custom}\n");
        $I->writeProjectFile('tests/early.php', '<?php echo "[bootstrap]";');
        $I->writeProjectFile('tests/Unit/EnvCest.php', '<?php class EnvCest { /** @env mars */ function a() {} function b() {} }');
        $I->runCodecept('run', 'Unit', 'EnvCest', '--bootstrap', 'tests/early.php');
        $I->seeSuccess();
        foreach (['[bootstrap]', "'reporters' option is not supported", 'Environment mars was not configured but used in test', 'OK (1 test, 0 assertions)'] as $text) {
            $I->seeInOutput($text);
        }
    }

    public function showsStepsOfPageObjects(CliTester $I): void
    {
        $I->writeProjectFile('tests/Support/Login.php', '<?php namespace Support; class Login { function __construct(private UnitTester $I) {} function signIn(string $name) { $this->I->assertNotEmpty($name); $this->I->assertSame("davert", $name); } }');
        $I->writeProjectFile('tests/Unit/PageCest.php', '<?php class PageCest { function signs(Support\UnitTester $I, Support\Login $login) { $login->signIn("davert"); $I->assertTrue(true); $login->signIn("other"); } }');
        $I->runCodecept('run', 'Unit', 'PageCest', '--steps');
        $I->seeInOutput("Support\\Login: sign in \"davert\"\n   I assert not empty");
        $I->runCodecept('run', 'Unit', 'PageCest');
        $I->seeInOutput('Step  Assert same "davert","other"');
        $I->seeInOutput('5. $I->assertSame("davert","other") at tests/Support/Login.php:1');
    }

    public function findsTestsFromTheCurrentDirectory(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('some/where/codeception.yml', "paths: {tests: ../../tests, output: ../../out}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '-c', 'some/where/codeception.yml', 'tests/Unit/ATest.php');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }

    public function findsTestsNextToTheConfiguration(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('codeception.yml', "paths: {tests: ., output: out}\nsuites: {Unit: {path: .}}");
        $I->writeProjectFile('ATest.php', '<?php class ATest extends PHPUnit\Framework\TestCase { function testA() ' . Codecept::PASS . ' }');
        $I->runCodecept('run', 'ATest.php');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }
}

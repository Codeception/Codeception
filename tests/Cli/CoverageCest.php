<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Attribute\Group;
use Codeception\Example;
use Tests\Support\CliTester;

#[Group('server')]
final class CoverageCest
{
    public function _before(): void
    {
        extension_loaded('pcov') || extension_loaded('xdebug') || throw new \PHPUnit\Framework\SkippedWithMessageException('Needs a coverage driver');
    }

    private function covered(CliTester $I, string $class, string $report = 'coverage.xml'): string
    {
        $xml = simplexml_load_string($I->grabProjectFile("tests/_output/$report"));
        $metrics = $xml->xpath("//file[contains(@name, '$class.php')]/metrics")[0] ?? null;
        return $metrics ? "$metrics[coveredstatements]/$metrics[statements]" : 'none';
    }

    public function writesEveryKindOfReport(CliTester $I): void
    {
        $types = ['xml', 'html', 'text', 'crap4j', 'cobertura', 'phpunit'];
        $I->runCodecept('run', 'Unit', 'CalculatorTest', ...array_map(static fn(string $type) => "--coverage-$type", $types));
        $I->seeSuccess();
        $I->assertSame('1/1', $this->covered($I, 'Calculator'));
        foreach (['coverage/index.html', 'coverage.txt', 'crap4j.xml', 'cobertura.xml', 'coverage-phpunit/index.xml', 'coverage.serialized'] as $file) {
            $I->assertStringContainsString($file === 'crap4j.xml' ? 'add' : 'Calculator', $I->grabProjectFile("tests/_output/$file"), $file);
        }
        $I->seeInOutput('Code Coverage Report');
        $I->seeInOutput("Calculator\n  Methods: 100.00%");
        $I->seeInOutput('Serialized report generated in coverage.serialized');
    }

    public function printsWithoutWritingAnything(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'CalculatorTest', '--coverage', '--disable-coverage-php', '-o', 'coverage: show_only_summary: true');
        $I->seeSuccess();
        $I->seeInOutput('Code Coverage Report Summary:');
        $I->dontSeeInOutput("Calculator\n");
        $I->dontSeeProjectFile('tests/_output/coverage.serialized');

        $I->runCodecept('run', 'Unit', 'CalculatorTest', '--coverage-xml', '-o', 'coverage: enabled: false');
        $I->seeInOutput('CodeCoverage is disabled');
        $I->dontSeeProjectFile('tests/_output/coverage.xml');
    }

    public function choosesFiles(CliTester $I): void
    {
        $I->writeProjectFile('src/Idle.php', "<?php\nclass Idle\n{\n    public function rests()\n    {\n        return true;\n    }\n}\n");
        $I->writeProjectFile('src/Deep/Legacy.inc', '<?php function legacy() { return 1; }');
        $I->writeProjectFile('tests/Unit/LegacyTest.php', '<?php class LegacyTest extends PHPUnit\Framework\TestCase { function testIt() { require_once codecept_root_dir("src/Deep/Legacy.inc"); $this->assertSame(1, legacy()); } }');
        $run = static fn(string ...$options) => $I->runCodecept('run', 'Unit', '--filter', 'adds|It', '--coverage-xml', ...$options);
        $run();
        $I->assertSame('none', $this->covered($I, 'Idle'), 'files that no test has loaded are left out');
        $run('-o', 'coverage: show_uncovered: true');
        $I->assertSame('0/1', $this->covered($I, 'Idle'));
        $run('-o', 'coverage: exclude: [src/Calc*]', '-o', 'coverage: show_uncovered: true');
        $I->assertSame('none', $this->covered($I, 'Calculator'));
        $I->writeProjectFile('codeception.yml', str_replace('[src/*]', "['src/*.inc']", $I->grabProjectFile('codeception.yml')));
        $run();
        $I->assertStringContainsString('Legacy.inc', $I->grabProjectFile('tests/_output/coverage.xml'));
        $I->assertSame('none', $this->covered($I, 'Calculator'));
    }

    public function limitsTestsToTheCodeTheyAreMeantFor(CliTester $I): void
    {
        $I->writeProjectFile('src/Other.php', "<?php\nclass Other\n{\n    public function one()\n    {\n        return 1;\n    }\n}\n");
        $code = '<?php use PHPUnit\Framework\Attributes\{CoversClass, CoversNothing, UsesClass};
            #[CoversClass(Calculator::class)] %s class %s { public function testBoth() { require_once codecept_root_dir("src/Other.php"); PHPUnit\Framework\Assert::assertSame(3, new Calculator()->add(new Other()->one(), 2)); } }';
        $I->writeProjectFile('tests/Unit/LimitedTest.php', sprintf($code, '', 'LimitedTest extends PHPUnit\Framework\TestCase'));
        $I->writeProjectFile('tests/Unit/LimitedCest.php', sprintf($code, '', 'LimitedCest'));
        $I->writeProjectFile('tests/Unit/HonestCest.php', sprintf($code, '#[UsesClass(Other::class)]', 'HonestCest'));
        $I->writeProjectFile('tests/Unit/IdleCest.php', str_replace('#[CoversClass(Calculator::class)]', '#[CoversNothing]', sprintf($code, '', 'IdleCest')));
        foreach (['LimitedTest', 'LimitedCest'] as $name) {
            $I->runCodecept('run', 'Unit', $name, '--coverage-xml');
            $I->seeSuccess();
            $I->assertSame(['1/1', '0/1'], [$this->covered($I, 'Calculator'), $this->covered($I, 'Other')], $name);
            $I->runCodecept('run', 'Unit', $name, '--coverage-xml', '-o', 'coverage: strict_covers_annotation: true');
            $I->seeFailure();
            $I->seeInOutput('UnintentionallyCoveredCodeException');
        }
        $I->runCodecept('run', 'Unit', 'HonestCest', '--coverage-xml', '-o', 'coverage: strict_covers_annotation: true');
        $I->seeSuccess();
        $I->runCodecept('run', 'Unit', 'IdleCest', '--coverage-xml');
        $I->assertStringNotContainsString('coveredstatements="1"', $I->grabProjectFile('tests/_output/coverage.xml'));
    }

    #[Examples('0')]
    #[Examples('1')]
    public function coversCodeBehindAWebServer(CliTester $I, Example $example): void
    {
        $I->startServer('-d', "display_errors=$example[0]");
        $I->runCodecept('run', 'Web', '--coverage-xml');
        $I->seeSuccess();
        $I->assertSame('1/1', $this->covered($I, 'Calculator'));
    }

    private function startApplication(CliTester $I): void
    {
        $I->writeProjectFile('index.php', <<<'PHP'
            <?php
            $path = strtok($_SERVER['REQUEST_URI'], '?');
            file_put_contents(__DIR__ . '/requests.log', json_encode([$path, array_change_key_case(getallheaders()), $_COOKIE]) . "\n", FILE_APPEND);
            if ($path === '/c3/report/clover') {
                echo '<coverage/>';
            } elseif ($path === '/c3/report/html') {
                (new PharData($file = sys_get_temp_dir() . '/' . uniqid() . '.tar'))->addFromString('index.html', 'remote page');
                readfile($file);
                unlink($file);
            } elseif ($path === '/c3/report/crap4j') {
                header('X-Codeception-CodeCoverage-Error: disk is full', true, 500);
            } elseif ($path === '/') {
                file_exists(__DIR__ . '/broken') && setcookie('CODECEPTION_CODECOVERAGE_ERROR', 'cannot write');
                echo 42;
            }
            PHP);
        $I->startServer();
    }

    public function fetchesReportsOfRemoteApplications(CliTester $I): void
    {
        $this->startApplication($I);
        $I->writeProjectFile('codeception.yml', str_replace('coverage:', "coverage:\n    remote_context_options: {http: {header: 'Authorization: secret'}}", $I->grabProjectFile('codeception.yml')));
        $I->runCodecept('run', 'Web', '--coverage-xml', '--coverage-html', '-o', 'coverage: remote: true', '-o', 'coverage: remote_config: other.yml');
        $I->seeSuccess();
        $I->assertSame('<coverage/>', $I->grabProjectFile('tests/_output/Web.remote.coverage.xml'));
        $I->assertSame('remote page', $I->grabProjectFile('tests/_output/Web.remote.coverage/index.html'));
        [$clear, $page] = array_map(static fn(string $line) => json_decode($line, true), explode("\n", $I->grabProjectFile('requests.log')));
        $I->assertSame('/c3/report/clear', $clear[0]);
        $I->assertSame(
            ['secret', 'clear', 'Web', 'other.yml'],
            [$clear[1]['authorization'], $clear[1]['x-codeception-codecoverage'], $clear[1]['x-codeception-codecoverage-suite'], $clear[1]['x-codeception-codecoverage-config']],
        );
        $I->assertSame(
            ['CodeCoverage' => 'HomeCest:showsTheAnswer', 'CodeCoverage_Suite' => 'Web', 'CodeCoverage_Config' => 'other.yml'],
            json_decode($page[2]['CODECEPTION_CODECOVERAGE'], true),
        );
    }

    public function reportsProblemsOfRemoteApplications(CliTester $I): void
    {
        $this->startApplication($I);
        $I->runCodecept('run', 'Web', '--coverage-crap4j', '-o', 'coverage: remote: true');
        $I->seeFailure();
        $I->seeInOutput('disk is full');
        $I->writeProjectFile('broken', '');
        $I->runCodecept('run', 'Web', '--coverage-xml', '-o', 'coverage: remote: true');
        $I->seeFailure();
        $I->seeInOutput('RemoteCoverage: cannot write');
        $I->runCodecept('run', 'Web', '--coverage-xml', '-o', "coverage: c3_url: 'http://127.0.0.1:1'");
        $I->seeFailure();
        $I->seeInOutput('Remote coverage is not available at http://127.0.0.1:1/c3/report/serialized');
    }

    public function translatesPathsOfAContainer(CliTester $I): void
    {
        $I->startServer();
        $I->runCodecept('run', 'Web', '--coverage-xml', '-vvv', '-o', 'coverage: work_dir: ' . codecept_root_dir());
        $I->seeSuccess();
        $I->seeInOutput('Replacing all instances of ' . codecept_root_dir());
    }

    public function mergesTheCoverageOfSuites(CliTester $I): void
    {
        $I->amInAProject("coverage: {enabled: true, include: [src/*]}\nsuites: {First: {}, Second: {}}");
        foreach (['First', 'Second'] as $name) {
            $I->writeProjectFile("src/$name.php", "<?php\nclass {$name}Part\n{\n    public function one()\n    {\n        return 1;\n    }\n}\n");
            $I->writeTest("{$name}Test", "function testIt() { require_once codecept_root_dir('src/$name.php'); \$this->assertSame(1, new {$name}Part()->one()); }", $name);
        }
        $I->runCodecept('run', '--coverage-text');
        $I->assertMatchesRegularExpression('~Lines:\s+100.00% \(2/2\)~', $I->grabOutput());
    }
}

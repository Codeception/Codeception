<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Codeception\Util\FileSystem;
use Tests\Support\CliTester;
use Tests\Support\Helper\Codecept;

final class CoverageCest
{
    public function _before(): void
    {
        extension_loaded('pcov') || extension_loaded('xdebug') || throw new \PHPUnit\Framework\SkippedWithMessageException('Needs a coverage driver');
    }

    private function covered(CliTester $I, string $class, string $report = 'tests/_output/coverage.xml'): string
    {
        $xml = simplexml_load_string($I->grabProjectFile($report));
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
        $I->assertMatchesRegularExpression('~<test name="CalculatorTest:adds" [^>]*time="0\.0*[1-9]~', $I->grabProjectFile('tests/_output/coverage-phpunit/index.xml'));
        $I->assertMatchesRegularExpression('~<build .*<driver name="(pcov|xdebug)" version="\d~is', $I->grabProjectFile('tests/_output/coverage-phpunit/index.xml'));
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
        foreach (['small' => false, 'medium' => true, 'large' => true] as $size => $isExempt) {
            $attribute = '#[PHPUnit\Framework\Attributes\\' . ucfirst($size) . ']';
            $I->writeProjectFile('tests/Unit/SizedTest.php', sprintf($code, $attribute, 'SizedTest extends PHPUnit\Framework\TestCase'));
            $I->runCodecept('run', 'Unit', 'SizedTest', '--coverage-phpunit', '-o', 'coverage: strict_covers_annotation: true');
            $isExempt ? $I->seeSuccess() : $I->seeFailure();
            $isExempt && $I->assertStringContainsString("size=\"$size\"", $I->grabProjectFile('tests/_output/coverage-phpunit/index.xml'));
        }
        $I->writeProjectFile('tests/Unit/IdleMethodCest.php', str_replace(['#[CoversClass(Calculator::class)]', 'public function'], ['', '#[CoversNothing] public function'], sprintf($code, '', 'IdleMethodCest')));
        foreach (['IdleCest', 'IdleMethodCest'] as $name) {
            $I->runCodecept('run', 'Unit', $name, '--coverage-xml');
            $I->seeSuccess();
            $I->assertStringNotContainsString('coveredstatements="1"', $I->grabProjectFile('tests/_output/coverage.xml'));
        }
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
        $I->writeProjectFile('codeception.yml', str_replace('coverage:', "coverage:\n    remote_context_options: {http: {header: \"Authorization: secret\\r\\n\"}}", $I->grabProjectFile('codeception.yml')));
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

    public function sendsTheCookieToOtherHosts(CliTester $I): void
    {
        $this->startApplication($I);
        $I->writeProjectFile('tests/Web/HostCest.php', '<?php class HostCest { function visits(Support\WebTester $I) { $I->amOnUrl("http://localhost:" . (include "port.php")["port"]); } }');
        $I->runCodecept('run', 'Web', 'HostCest', '--coverage-xml', '-o', 'coverage: remote: true');
        $I->seeSuccess();
        $request = json_decode(explode("\n", $I->grabProjectFile('requests.log'))[1], true);
        $I->assertStringStartsWith('localhost', $request[1]['host']);
        $I->assertStringContainsString('HostCest:visits', $request[2]['CODECEPTION_CODECOVERAGE']);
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
        $I->dontSeeInOutput('/c3/report/clear');
    }

    public function translatesPathsOfAContainer(CliTester $I): void
    {
        foreach (['src', 'container/src'] as $directory) {
            $I->writeProjectFile("$directory/answer.php", "<?php\nfunction answer()\n{\n    return 42;\n}\n");
        }
        $I->writeProjectFile('codeception.yml', str_replace('[src/*]', "['*src/*']", $I->grabProjectFile('codeception.yml')));
        $I->writeProjectFile('index.php', '<?php require getenv("AUTOLOAD"); require __DIR__ . "/c3.php"; require __DIR__ . "/container/src/answer.php"; echo answer();');
        $container = realpath($I->grabProjectFiles('container')[0]);
        $I->startServer('-d', "pcov.directory=$container");
        $I->runCodecept('run', 'Web', '--coverage-xml', '-o', "coverage: work_dir: $container");
        $I->seeSuccess();
        $files = simplexml_load_string($I->grabProjectFile('tests/_output/coverage.xml'))->xpath('//file[metrics/@coveredstatements="1"]/@name');
        $I->assertSame(array_map(realpath(...), $I->grabProjectFiles('src/answer.php')), array_map(strval(...), $files));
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

    public function writesReportsWhereItIsTold(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {coverage: {enabled: true, include: [src/*]}}}');
        $I->writeProjectFile('src/one.php', "<?php\nfunction one()\n{\n    return 1;\n}\n");
        $I->writeTest('ATest', 'function testA() { require_once codecept_root_dir("src/one.php"); $this->assertSame(1, one()); }');
        $I->runCodecept('run', '--coverage-xml=own.xml', '--coverage-html=site', '--coverage-cobertura', '--coverage-crap4j');
        $I->seeSuccess();
        $I->assertStringContainsString('one.php', $I->grabProjectFile('out/own.xml'));
        $I->grabProjectFile('out/site/index.html');
        $I->seeInOutput('Cobertura report generated in cobertura.xml');
        $I->seeInOutput('Crap4j report generated in crap4j.xml');
        $I->runCodecept('run', '--coverage', '-o', 'coverage: path_coverage: true');
        $I->seeInOutput(extension_loaded('xdebug') ? 'Branches:' : 'path coverage');
    }

    public function coversIncludedProjects(CliTester $I): void
    {
        $I->amInAProject('include: [part]');
        $I->writeProjectFile('part/codeception.yml', "suites: {Unit: {}}\ncoverage: {enabled: true, include: [src/*]}");
        $I->writeProjectFile('part/src/one.php', "<?php\nfunction one()\n{\n    return 1;\n}\n");
        $I->writeProjectFile('part/tests/Unit/BTest.php', '<?php class BTest extends PHPUnit\Framework\TestCase { function testB() { require_once codecept_root_dir("src/one.php"); $this->assertSame(1, one()); } }');
        $I->runCodecept('run', '--coverage-text');
        $I->assertMatchesRegularExpression('~Lines:\s+100.00% \(1/1\)~', $I->grabOutput());
    }

    public function coversTheProjectIfNothingIsIncluded(CliTester $I): void
    {
        $I->amInAProject("coverage: {enabled: true}\nsuites: {Unit: {}}");
        foreach (['src/one', 'src/two', 'vendor/three'] as $file) {
            $I->writeProjectFile("$file.php", "<?php\nfunction " . basename($file) . "()\n{\n    return 1;\n}\n");
        }
        $I->writeTest('ATest', 'function testA() { array_map(static fn($file) => require_once codecept_root_dir("$file.php"), ["src/one", "src/two", "vendor/three"]); $this->assertSame(2, one() + three()); }');
        $I->runCodecept('run', '--coverage-text');
        $I->seeSuccess();
        $I->assertMatchesRegularExpression('~Lines:\s+50.00% \(1/2\)~', $I->grabOutput());
        $I->runCodecept('run', '--coverage-text', '-o', 'coverage: exclude: [src/two.php]');
        $I->assertMatchesRegularExpression('~Lines:\s+100.00% \(1/1\)~', $I->grabOutput());
    }

    public function warnsIfNoCodeIsCovered(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'CalculatorTest', '--coverage-xml', '--coverage-html', '-o', 'coverage: exclude: [src]');
        $I->seeSuccess();
        $I->seeInOutput('WARNING: No code is covered, as no file matches `coverage: include:` src/*');
        $I->assertSame('none', $this->covered($I, 'Calculator'));
        $I->grabProjectFile('tests/_output/coverage/index.html');
    }

    public function coversFilesThatAnotherSuiteHasLoaded(CliTester $I): void
    {
        $I->amInAProject(<<<'YAML'
            suites:
                First: {coverage: {enabled: true, include: [src/First.php]}}
                Second: {coverage: {enabled: true, include: [src/Second.php]}, env: {ci: {coverage: {include: [src/Third.php]}}}}
            YAML);
        $files = ['src/First', 'src/Second', 'src/Third'];
        foreach ($files as $file) {
            $I->writeProjectFile("$file.php", "<?php\nfunction " . basename($file) . "()\n{\n    return 1;\n}\n");
        }
        foreach (['First', 'Second'] as $suite) {
            $I->writeTest("{$suite}Test", 'function testIt() { array_map(static fn($file) => require_once codecept_root_dir("$file.php"), ' . var_export($files, true) . '); $this->assertSame(3, First() + Second() + Third()); }', $suite);
        }
        $I->runCodecept('run', '--coverage-xml');
        $I->assertSame(['1/1', '1/1', 'none'], array_map(fn(string $file) => $this->covered($I, $file, 'out/coverage.xml'), ['First', 'Second', 'Third']));
        $I->runCodecept('run', '--coverage-xml', '--env', 'ci');
        $I->assertSame(['1/1', '1/1', '1/1'], array_map(fn(string $file) => $this->covered($I, $file, 'out/coverage.xml'), ['First', 'Second', 'Third']));
    }

    public function survivesADamagedCache(CliTester $I): void
    {
        array_map(static fn(string $name) => $I->haveVariable($name, realpath($I->grabProjectFiles('src')[0]) . '/../tmp'), ['TMPDIR', 'TMP', 'TEMP']);
        $I->writeProjectFile('tmp/any', '');
        $run = function () use ($I): void {
            $I->runCodecept('run', 'Unit', 'CalculatorTest', '--coverage-xml');
            $I->seeSuccess();
            $I->dontSeeInOutput('unserialize');
            $I->dontSeeInOutput('file_put_contents');
            $I->assertSame('1/1', $this->covered($I, 'Calculator'));
        };
        $run();
        $entries = $I->grabProjectFiles('tmp/codeception-coverage-*/*');
        $I->assertNotEmpty($entries);
        array_map(static fn(string $entry) => file_put_contents($entry, 'O:8:"broken'), $entries);
        $run();
        array_map(static fn(string $entry) => unlink($entry) && mkdir($entry), $entries);
        $run();
        FileSystem::deleteDir(dirname($entries[0]));
        touch(dirname($entries[0]));
        $run();
    }

    public function writesTheOtherReportsIfOneFails(CliTester $I): void
    {
        $I->writeProjectFile('blocked', '');
        $I->runCodecept('run', 'Unit', 'BrokenCest', '--ext', 'RunFailed', '--coverage-xml=../../blocked/a.xml', '--xml=../../blocked/b.xml', '--phpunit-xml=new/c.xml', '--html=new/d.html', '--coverage-text=new/e.txt');
        $I->seeFailure();
        $I->seeInOutput("Can't write the report");
        foreach (['failed', 'new/c.xml', 'new/d.html', 'new/e.txt', 'coverage.serialized'] as $file) {
            $I->grabProjectFile("tests/_output/$file");
        }
    }

    public function warnsAboutTargetsThatAreNotCovered(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/ForeignTest.php', '<?php #[PHPUnit\Framework\Attributes\CoversClass(ArrayObject::class)] class ForeignTest extends PHPUnit\Framework\TestCase { function testA() { $this->assertCount(0, new ArrayObject()); } }');
        $I->runCodecept('run', 'Unit', 'ForeignTest', '--coverage-xml');
        $I->seeSuccess();
        $I->seeInOutput('WARNING: Class ArrayObject is not a valid target for code coverage in ForeignTest:testA');
    }

    public function asksTheBrowserForItsAddressWhenTestsStart(CliTester $I): void
    {
        $this->startApplication($I);
        $I->writeProjectFile('tests/Support/Helper/Address.php', '<?php namespace Support\Helper; class Address extends \Codeception\Module { function _beforeSuite(array $settings = []) { $this->getModule("PhpBrowser")->_reconfigure(["url" => "http://127.0.0.1:' . $I->grabPort() . '"]); } }');
        $I->writeProjectFile('tests/Web.suite.yml', "actor: WebTester\nmodules: {enabled: [{PhpBrowser: {url: 'http://127.0.0.1:1'}}, \\Support\\Helper\\Address]}");
        $I->runCodecept('run', 'Web', '--coverage-xml', '-o', 'coverage: remote: true');
        $I->seeSuccess();
        $I->assertSame('<coverage/>', $I->grabProjectFile('tests/_output/Web.remote.coverage.xml'));
    }

    public function trustsOnlyTheFileOfALocalServer(CliTester $I): void
    {
        $I->writeProjectFile('index.php', '<?php require getenv("AUTOLOAD"); $coverage = Codeception\Coverage\PhpCodeCoverageFactory::create([]); echo str_contains($_SERVER["REQUEST_URI"], "serialized") ? serialize($coverage) : 42;');
        $I->startServer();
        $I->runCodecept('run', 'Web', '--coverage-xml');
        $I->seeFailure();
        $I->seeInOutput('No code coverage has been received');
    }

    public function showsUncoveredFilesOfASuite(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {coverage: {enabled: true, include: [src/*], show_uncovered: true}}}');
        $I->writeProjectFile('src/idle.php', "<?php\nfunction idle()\n{\n    return 1;\n}\n");
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '--coverage-text', '--coverage-phpunit');
        $I->assertMatchesRegularExpression('~Lines:\s+0.00% \(0/1\)~', $I->grabOutput());
    }

    public function measuresOnlySuitesThatAskForIt(CliTester $I): void
    {
        $I->amInAProject("coverage: {enabled: true, include: [src/*]}\nsuites: {First: {}, Second: {coverage: {enabled: false}}}");
        foreach (['First', 'Second'] as $name) {
            $I->writeProjectFile("src/$name.php", "<?php\nfunction $name()\n{\n    return 1;\n}\n");
            $I->writeTest("{$name}Test", "function testIt() { require_once codecept_root_dir('src/$name.php'); \$this->assertSame(1, $name()); }", $name);
        }
        $I->runCodecept('run', '--coverage-text');
        $I->assertMatchesRegularExpression('~Lines:\s+100.00% \(1/1\)~', $I->grabOutput());
    }

    public function ratesTheCoverage(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'CalculatorTest', '--coverage-html', '-o', 'coverage: low_limit: 20', '-o', 'coverage: high_limit: 50');
        $I->assertStringContainsString('20% to 50%', html_entity_decode(strip_tags($I->grabProjectFile('tests/_output/coverage/index.html'))));
    }
}

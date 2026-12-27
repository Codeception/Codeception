<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Tests\Support\CliTester;
use Tests\Support\Helper\Codecept;

final class SelectionCest
{
    public function ignoresHiddenFiles(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->writeProjectFile('tests/Unit/._ATest.php', 'binary');
        $I->writeProjectFile('tests/Unit/._a.feature', 'binary');
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }

    public function filtersDataSetsLikePhpunit(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('DataTest', '/** @dataProvider data */ function testData($x) { $this->assertTrue($x); } static function data() { return ["good one" => [true], "bad" => [false], [true]]; }');
        $I->runCodecept('run', '--filter', 'with data set "good one"');
        $I->seeInOutput('OK (1 test, 1 assertion)');
        $I->runCodecept('run', '--filter', 'testData with data set #0');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }

    public function combinesEnvironments(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {env: {chrome: ~, firefox: ~}}}');
        $I->writeTest('EnvTest', '
            #[C\Env("chrome, firefox")] function testBoth() ' . Codecept::PASS . '
            function testA() { $isFirst = !is_file("flag"); touch("flag"); $this->assertFalse($isFirst); }
            /** @depends testA */ function testB() ' . Codecept::PASS);
        $I->runCodecept('run', '--env', 'chrome, firefox', '--filter', 'Both');
        $I->seeInOutput('OK (1 test');
        $I->runCodecept('run', '--env', 'chrome', '--env', 'firefox');
        $I->seeInOutput('Tests: 4, Assertions: 3, Failures: 1, Skipped: 1.');
    }

    public function findsTestsOfSuitesWithOtherDirectories(CliTester $I): void
    {
        $I->amInAProject('suites: {api: {path: Custom}}');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS . ' function testB() ' . Codecept::PASS, 'Custom');
        $I->runCodecept('run', 'api:testB');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }

    public function keepsDependentTestsInOneShard(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', '/** @depends testZ */ function testA() ' . Codecept::PASS . ' function testB() ' . Codecept::PASS . ' function testC() ' . Codecept::PASS . ' function testZ() ' . Codecept::PASS);
        $tests = 0;
        foreach (['1/4', '2/4', '3/4', '4/4'] as $shard) {
            $I->runCodecept('run', '--shard', $shard);
            $I->dontSeeInOutput('Skipped');
            $tests += preg_match('~OK \((\d+) test~', $I->grabOutput(), $match) ? (int) $match[1] : 0;
        }
        $I->assertSame(4, $tests);
    }

    public function selectsRangesOfDataSets(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', '/** @dataProvider data */ function testA($x) { $this->assertTrue($x); } static function data() { return [[false], [true], [true], [false]]; }');
        foreach (['ATest:testA#1-2', 'ATest:#1-2'] as $range) {
            $I->runCodecept('run', 'Unit', $range);
            $I->seeInOutput('OK (2 tests, 2 assertions)');
        }
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { #[Codeception\Attribute\Examples("a"), Codeception\Attribute\Examples("b")] function shows() {} }');
        $I->runCodecept('run', 'Unit', 'ACest:shows#1');
        $I->seeInOutput('Shows | "b"');
        $I->seeInOutput('OK (1 test');
    }

    public function shufflesTheSameWayForASeed(CliTester $I): void
    {
        $I->amInAProject("settings: {shuffle: true}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', implode(' ', array_map(static fn(string $name) => "function test$name() " . Codecept::PASS, range('A', 'L'))));
        $order = static function (string $seed) use ($I): array {
            $I->runCodecept('run', '--seed', $seed);
            preg_match_all('~ATest: (\w)~', $I->grabOutput(), $match);
            return $match[1];
        };
        $I->assertSame($order('5'), $order('5'));
        $I->assertNotSame($order('5'), $order('6'));
        $I->assertCount(12, $order('6'));
    }

    public function forgetsFailuresOnceTheyAreFixed(CliTester $I): void
    {
        $I->amInAProject("extensions: {enabled: [RunFailed]}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testA() { $this->fail(); }');
        $I->runCodecept('run');
        $I->grabProjectFile('out/failed');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '-g', 'failed');
        $I->seeSuccess();
        $I->dontSeeProjectFile('out/failed');
    }

    public function skipsPackagesInsideOfASuite(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('codeception.yml', "paths: {tests: ., output: out}\nsuites: {Unit: {path: .}}");
        foreach (['ATest' => 'own', 'BTest' => 'vendor/some', 'CTest' => 'node_modules/some'] as $class => $directory) {
            $I->writeProjectFile("$directory/$class.php", "<?php class $class extends PHPUnit\\Framework\\TestCase { function testIt() " . Codecept::PASS . ' }');
        }
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }

    public function rerunsOnlyTheTestThatFailed(CliTester $I): void
    {
        $I->amInAProject("extensions: {enabled: [RunFailed]}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testShow() { $this->fail(); } function testShowAll() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 2, Assertions: 1, Failures: 1.');
        $I->runCodecept('run', '-g', 'failed');
        $I->seeInOutput('Tests: 1, Assertions: 0, Failures: 1.');
    }

    public function rerunsFailedTestsWithUrlsInTheirNames(CliTester $I): void
    {
        $I->amInAProject("extensions: {enabled: [RunFailed]}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', '/** @dataProvider data */ function testUrl($x) { $this->fail(); } static function data() { return ["http://example.com\\\\a" => [1]]; }');
        $I->runCodecept('run');
        $I->runCodecept('run', '-g', 'failed');
        $I->seeInOutput('Tests: 1, Assertions: 0, Failures: 1.');
    }

    public function filtersByNamesOfClasses(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/BATest.php', '<?php namespace Shop\Unit; class BATest extends \PHPUnit\Framework\TestCase { function testA() { $this->assertTrue(true); } }');
        $I->runCodecept('run', 'Unit', '--filter', 'Shop\Unit\BATest');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }

    public function addsGroupsOfAttributesAndAnnotations(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {env: {a: ~, b: ~}}}');
        $I->writeTest('ATest', '/** @group abc def
            * @env a
            * @before twice */ #[C\Group("x"), C\Env("b"), C\Before("twice")] function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '-g', 'def', '--env', 'a');
        $I->seeInOutput('OK (1 test');
        $I->runCodecept('run', '--env', 'b');
        $I->seeInOutput('OK (1 test');
        $I->runCodecept('run', '-x', 'x', '--env', 'b');
        $I->seeInOutput('No tests executed');
    }

    public function filtersByClassEvenIfItsNameIsAPattern(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/DbTest.php', '<?php namespace App\Service; class DbTest extends \PHPUnit\Framework\TestCase { function testA() { $this->assertTrue(true); } }');
        $I->runCodecept('run', 'Unit', '--filter', 'App\Service\DbTest');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }

    public function groupsDataSetsByTheirWholeName(CliTester $I): void
    {
        $I->amInAProject("groups: {few: [tests/Unit/ATest.php:testA@a, tests/Unit/ATest.php:testB#1]}\nsuites: {Unit: {}}");
        $sets = implode(', ', array_map(static fn(int $i) => "[$i]", range(0, 11)));
        $I->writeTest('ATest', '/** @dataProvider names */ function testA($x) ' . Codecept::PASS . ' static function names() { return ["a" => [1], "ab" => [2]]; }
            /** @dataProvider numbers */ function testB($x) ' . Codecept::PASS . " static function numbers() { return [$sets]; }");
        $I->runCodecept('run', '-g', 'few');
        $I->seeInOutput('OK (2 tests');
    }

    public function rerunsFailedTestsWithTheirDependencies(CliTester $I): void
    {
        $I->amInAProject("extensions: {enabled: [Codeception\\Extension\\RunFailed]}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS . '
            #[C\Depends("testA")] function testB() ' . Codecept::PASS . '
            #[C\Depends("testB")] function testC() { $this->fail("still broken"); } function testD() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->runCodecept('run', '-g', 'failed');
        $I->seeFailure();
        $I->seeInOutput('Tests: 3, Assertions: 2, Failures: 1.');
    }

    public function noticesMissingTestsOfIncludedProjects(CliTester $I): void
    {
        $I->amInAProject("include: [part]\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->writeProjectFile('part/codeception.yml', 'paths: {tests: renamed}');
        foreach ([[], ['.'], ['*::Unit']] as $arguments) {
            $I->runCodecept('run', ...$arguments);
            $I->seeFailure();
            $I->seeInOutput('of the tests does not exist');
        }
    }

    public function groupsWholeProjectsAndTheirDataSets(CliTester $I): void
    {
        $I->amInAProject("groups: {back: [packages/back], all: [.], blank: ['tests/Unit/ATest.php:testA@1 ']}\ninclude: [packages/*]\nsuites: {Unit: {}}");
        $I->writeTest('ATest', '/** @dataProvider sets */ function testA($x) ' . Codecept::PASS . ' static function sets() { return ["1 " => [1], "1 b" => [2]]; }');
        $I->writeProjectFile('packages/back/codeception.yml', 'suites: {Unit: {}}');
        $I->writeProjectFile('packages/back/tests/Unit/BackTest.php', '<?php class BackTest extends PHPUnit\Framework\TestCase { function testB() ' . Codecept::PASS . ' }');
        foreach (['back' => 1, 'blank' => 1, 'all' => 3] as $group => $count) {
            $I->runCodecept('run', '-g', $group);
            $I->seeInOutput("OK ($count test");
        }
    }

    public function runsScenariosWithACommaByPath(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {actor: UnitTester}}');
        $I->writeProjectFile('tests/Unit/pay.feature', "Feature: Pay\n Scenario: pay, then ship\n Scenario: other\n");
        $I->runCodecept('run', 'tests/Unit/pay.feature:pay, then ship');
        $I->seeInOutput('Unit Tests (1)');
        $I->runCodecept('gherkin:snippets', 'Unit', 'pay.feature');
        $I->seeSuccess();
        $I->runCodecept('dry-run', 'Unit', 'typo.feature');
        $I->seeFailure();
        $I->seeInOutput('typo.feature');
    }

    public function runsLinkedFiles(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('shared.php', '<?php class LinkedTest extends PHPUnit\Framework\TestCase { function testA() ' . Codecept::PASS . ' }');
        $I->writeTest('ATest', 'function testB() ' . Codecept::PASS);
        $I->linkProjectFile('shared.php', 'tests/Unit/LinkedTest.php');
        $I->linkProjectFile('deleted.php', 'tests/Unit/DanglingTest.php');
        $I->linkProjectFile('tests/Unit', 'tests/Unit/one');
        $I->linkProjectFile('tests', 'tests/Unit/two');
        $I->runCodecept('run', 'Unit');
        $I->seeInOutput('OK (2 tests');
        $I->runCodecept('run', 'tests/Unit/LinkedTest.php');
        $I->seeInOutput('OK (1 test');
    }

    #[Examples('--filter', '^((?!BTest).)*$', 2)]
    #[Examples('--filter', '/^(?!.*testA)/', 2)]
    #[Examples('--filter', '^ATest:(?!testA)', 1)]
    #[Examples('ATest:^(?!testA)', null, 1)]
    #[Examples('ATest:^test(?!A)', null, 1)]
    #[Examples('ATest:^testA$', null, 1)]
    #[Examples('ATest.php:/testA|testC/', null, 1)]
    #[Examples('ATest.php::testA', null, 1)]
    #[Examples('ATest::testA', null, 1)]
    #[Examples(':/testA|testC/', null, 2)]
    #[Examples('--filter', '^[^A]*$', 1)]
    public function filtersByExclusion(CliTester $I, Example $example): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        foreach (['ATest', 'BTest'] as $class) {
            $I->writeTest($class, 'function testA() ' . Codecept::PASS . ' function testB() ' . Codecept::PASS);
        }
        $I->runCodecept('run', 'Unit', ...array_filter([$example[0], $example[1]]));
        $I->seeInOutput("OK ($example[2] test");
    }

    public function acceptsListsInAttributes(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {env: {a: ~, b: ~}}}');
        $I->writeTest('ATest', '#[C\Env(["a", "b"]), C\Group(["x", "y"])] function testA() ' . Codecept::PASS . ' #[C\Env(""), C\Env("a"), C\Depends(["testA"])] function testB() ' . Codecept::PASS);
        $I->runCodecept('run', '--env', 'b');
        $I->seeInOutput('OK (2 tests');
        $I->runCodecept('run', '--env', 'a', '-g', 'x');
        $I->seeInOutput('OK (1 test');
    }

    public function rerunsFailedTestsOutsideTheProject(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('app/codeception.yml', "paths: {tests: ../tests, output: out}\nextensions: {enabled: [Codeception\\Extension\\RunFailed]}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', '/** @dataProvider sets */ function testA($x) { $this->assertNotSame(1, $x); } static function sets() { return ["row" => [1], "row#3" => [2]]; }');
        $I->runCodecept('run', '-c', 'app');
        foreach ([1, 2] as $_) {
            $I->runCodecept('run', '-c', 'app', '-g', 'failed');
            $I->seeFailure();
            $I->seeInOutput('Tests: 1, Assertions: 1, Failures: 1.');
        }
    }

    public function rerunsDependenciesOfOtherSuitesAndProjects(CliTester $I): void
    {
        $I->amInAProject("include: [part]\nextensions: {enabled: [Codeception\\Extension\\RunFailed]}\nsuites: {First: {}, Second: {}}");
        $I->writeProjectFile('part/codeception.yml', 'suites: {Unit: {}}');
        $test = '<?php class %s extends PHPUnit\Framework\TestCase { %s }';
        $I->writeProjectFile('tests/First/ATest.php', sprintf($test, 'ATest', 'function testA() ' . Codecept::PASS));
        $I->writeProjectFile('tests/Second/BTest.php', sprintf($test, 'BTest', '/** @depends ATest::testA */ function testB() { $this->fail("in root"); }'));
        $I->writeProjectFile('part/tests/Unit/CTest.php', sprintf($test, 'CTest', 'function testC() ' . Codecept::PASS . ' /** @depends testC */ function testD() { $this->fail("in part"); }'));
        $I->runCodecept('run');
        $I->runCodecept('run', '-g', 'failed');
        $I->seeInOutput('in root');
        $I->seeInOutput('in part');
        $I->seeInOutput('Tests: 4, Assertions: 2, Failures: 2.');
    }

    #[Examples(1)]
    #[Examples(2)]
    #[Examples(3)]
    public function shufflesWithoutBreakingDependencies(CliTester $I, Example $example): void
    {
        $I->amInAProject('suites: {Unit: {shuffle: true}}');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS . ' /** @depends testA */ function testB() ' . Codecept::PASS . ' /** @depends testB */ function testC() ' . Codecept::PASS);
        $I->runCodecept('run', '--seed', (string) $example[0]);
        $I->seeInOutput('OK (3 tests');
    }

    public function selectsSuitesOfAProjectThatIsCalledLikeAFile(CliTester $I): void
    {
        $I->amInAProject("include: [part]\nsuites: {}");
        $I->writeProjectFile('part.php', '<?php');
        $I->writeProjectFile('part/codeception.yml', 'suites: {A: {}, B: {}}');
        foreach (['A', 'B'] as $suite) {
            $I->writeProjectFile("part/tests/$suite/{$suite}Test.php", "<?php class {$suite}Test extends PHPUnit\\Framework\\TestCase { function testIt() " . Codecept::PASS . ' }');
        }
        $I->runCodecept('run', 'part::A,part::B');
        $I->seeInOutput('OK (2 tests');
    }

    public function readsGroupsOfIncludedProjectsFromTheRoot(CliTester $I): void
    {
        $I->amInAProject("include: [part]\nsuites: {Unit: {}}");
        $I->writeProjectFile('part/codeception.yml', "groups: {file: part/tests/file.txt, p_*: part/tests/part_*}\nsuites: {Unit: {}}");
        foreach (['', 'part/'] as $i => $directory) {
            $I->writeProjectFile("{$directory}tests/Unit/ATest.php", '<?php ' . ($i ? 'namespace Part;' : '') . ' class ATest extends \PHPUnit\Framework\TestCase { function testA() ' . Codecept::PASS . ' }');
        }
        $I->writeProjectFile('part/tests/file.txt', 'part/tests/Unit/ATest.php');
        $I->writeProjectFile('part/tests/part_1', 'tests/Unit/ATest.php');
        foreach (['file', 'p_1'] as $group) {
            $I->runCodecept('run', '-g', $group);
            $I->seeInOutput('OK (1 test');
        }
        $I->runCodecept('run', '-g', 'given', '-o', 'groups: given: [tests/Unit/ATest.php]');
        $I->seeInOutput('OK (1 test');
    }

    #[Examples('Unit,Api:testA', 2)]
    #[Examples('Unit:testD@a,b', 1)]
    #[Examples('tests/Unit:testD@x::y', 1)]
    #[Examples('tests/Unit/ATest.php::testA', 1)]
    #[Examples('tests/Unit/ATest.php:/testA|testD/', 3)]
    #[Examples('tests/Unit/ATest.php:^test(?!A)', 2)]
    #[Examples('tests/Unit/ATest.php:^test[^A]$', 0)]
    #[Examples('Unit:/^test[^A]/', 2)]
    #[Examples(':testA', 3)]
    #[Examples('part::Unit', 1)]
    #[Examples('part::Unit,Api', 2)]
    public function understandsNamesOfTests(CliTester $I, Example $example): void
    {
        $I->amInAProject("include: [part]\nsuites: {Unit: {}, Api: {}}");
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS . ' /** @dataProvider sets */ function testD() ' . Codecept::PASS . ' static function sets() { return ["a,b" => [], "x::y" => []]; }');
        $I->writeTest('BTest', 'function testA() ' . Codecept::PASS, 'Api');
        $I->writeProjectFile('part/codeception.yml', 'suites: {Unit: {}}');
        $I->writeProjectFile('part/tests/Unit/CTest.php', '<?php class CTest extends PHPUnit\Framework\TestCase { function testA() ' . Codecept::PASS . ' }');
        $I->runCodecept('run', $example[0]);
        $I->seeInOutput($example[1] ? "OK ($example[1] test" : 'No tests executed!');
    }

    public function selectsGroupsOfTheRootInIncludedProjects(CliTester $I): void
    {
        $I->amInAProject("include: [part]\ngroups: {list: [part/tests/Unit/ATest.php], 'g_*': tests/g_*}\nsuites: {Unit: {}}");
        $I->writeTest('BTest', 'function testB() ' . Codecept::PASS);
        $I->writeProjectFile('tests/g_root', 'part/tests/Unit/ATest.php');
        $I->writeProjectFile('part/codeception.yml', "groups: {'g_*': tests/g_*}\nsuites: {Unit: {}}");
        $I->writeProjectFile('part/tests/g_part', 'tests/Unit/ATest.php');
        $I->writeProjectFile('part/tests/Unit/ATest.php', '<?php class ATest extends PHPUnit\Framework\TestCase { function testA() ' . Codecept::PASS . ' }');
        foreach ([['-g', 'list'], ['tests', '-g', 'list'], [':testA', '-g', 'list'], ['-g', 'g_root'], ['-g', 'g_part'], ['tests', '-x', 'list']] as $arguments) {
            $I->runCodecept('run', ...$arguments);
            $I->seeInOutput('OK (1 test');
        }
    }

    public function filtersScenariosByTheEndOfTheirTitles(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {actor: UnitTester}}');
        $I->writeProjectFile('tests/Unit/a.feature', "Feature: A\n Scenario Outline: grid\n  Given <n>\n  Examples:\n   | n |\n   | 1 |\n   | 2 |\n   | 3 |\n");
        $I->runCodecept('run', 'tests/Unit/a.feature:grid \| (?!1)\d+$');
        $I->seeInOutput('Unit Tests (2)');
    }

    #[Examples('::Unit', 'could not be found')]
    #[Examples('tests/Unit/ATest.php::testA', "can't be used together", '--filter', 'testB')]
    #[Examples('Unit:testA', "can't be used together", '--filter', 'testB')]
    public function refusesContradictions(CliTester $I, Example $example): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', $example[0], ...array_slice(array_values(iterator_to_array($example)), 2));
        $I->seeFailure();
        $I->seeInOutput($example[1]);
    }

    public function tellsThatTheSuiteIsSkipped(CliTester $I): void
    {
        foreach (['Unit', 'Unit:Calculator'] as $target) {
            $I->runCodecept('run', $target, '--skip', 'Unit');
            $I->seeFailure();
            $I->seeInOutput("Suite 'Unit' is skipped");
        }
    }

    public function choosesARandomSeed(CliTester $I): void
    {
        $seeds = [];
        foreach ([1, 2] as $_) {
            $I->runCodecept('run', 'Unit', 'BrokenCest:passes', '-o', 'settings: shuffle: true');
            preg_match('~^\[Seed\] (\d+)$~m', $I->grabOutput(), $match);
            $seeds[] = $match[1];
        }
        $I->assertNotSame($seeds[0], $seeds[1]);
        $I->runCodecept('run', 'Unit', 'BrokenCest:passes');
        $I->dontSeeInOutput('[Seed]');
    }

    public function findsASuiteNextToADirectoryOfItsName(CliTester $I): void
    {
        $I->writeProjectFile('Unit/readme.md', '');
        $I->runCodecept('run', 'Unit', 'CalculatorTest');
        $I->seeInOutput('OK (3 tests');
    }

    public function selectsDataSetsByNameAndEnvironmentsInAnyOrder(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {env: {chrome: ~, firefox: ~}}}');
        $I->writeTest('ATest', '#[C\Env("chrome, firefox")] function testBoth() ' . Codecept::PASS . ' /** @dataProvider sets */ function testD() ' . Codecept::PASS . ' static function sets() { return ["real one" => [], "other" => []]; }');
        $I->runCodecept('run', '--env', 'firefox,chrome', '--filter', 'Both');
        $I->seeInOutput('OK (1 test');
        $I->runCodecept('run', 'Unit:@real.*');
        $I->seeInOutput('OK (1 test');
    }

    public function readsListsOfGroupsAndGroupsOfSuites(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {groups: {listed: [tests/Unit/CTest.php]}}}');
        $I->writeTest('ATest', '#[C\Group("a")] function testA() ' . Codecept::PASS);
        $I->writeTest('BTest', '#[C\Group("b")] function testB() ' . Codecept::PASS);
        $I->writeTest('CTest', 'function testC() ' . Codecept::PASS);
        $I->runCodecept('run', '-x', 'a,b');
        $I->seeInOutput('OK (1 test,');
        $I->runCodecept('run', '-g', 'listed');
        $I->seeInOutput('OK (1 test,');
    }

    public function keepsTestsOfAClassTogether(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        foreach (['A', 'B', 'C', 'D'] as $class) {
            $I->writeTest("{$class}Test", implode(' ', array_map(static fn(int $i) => "function test$i() " . Codecept::PASS, range(1, 4))));
        }
        $classes = static function (string ...$options) use ($I): string {
            $I->runCodecept('run', ...$options);
            preg_match_all('~(\w)Test: ~', $I->grabOutput(), $match);
            return preg_replace('~(.)\1+~', '$1', implode('', $match[1]));
        };
        $I->assertSame('ABCD', $classes());
        $I->assertSame(4, strlen($classes('--seed', '5', '-o', 'settings: shuffle: true')));
    }

    public function followsLinks(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->writeProjectFile('shared/BTest.php', '<?php class BTest extends PHPUnit\Framework\TestCase { function testB() ' . Codecept::PASS . ' }');
        $I->linkProjectFile('shared', 'tests/Unit/linked');
        $I->runCodecept('run');
        $I->seeInOutput('OK (2 tests');
    }

    public function findsTheClosestSuiteOfAFile(CliTester $I): void
    {
        $I->amInAProject('suites: {All: {path: .}, Deep: {path: Deep}}');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS, 'Deep');
        $I->runCodecept('run', 'tests/Deep/ATest.php');
        $I->seeInOutput('Deep Tests (1)');
        $I->runCodecept('run', '--skip', 'deep');
        $I->dontSeeInOutput('Deep Tests');
    }

    #[Examples(['--filter', '^User'], 1)]
    #[Examples(['--filter', 'signsIn$'], 3)]
    #[Examples(['tests/Unit/pay.feature:Fixes bug #12'], 1)]
    #[Examples(['tests/Unit/pay.feature:mail to a@b.c'], 1)]
    #[Examples(['tests/Unit/OtherTest.php:testData@x#1'], 1)]
    public function findsTestsByTheirNames(CliTester $I, Example $example): void
    {
        $I->amInAProject('suites: {Unit: {actor: UnitTester}}');
        $I->writeTest('UserTest', 'function testSignsIn() ' . Codecept::PASS);
        $I->writeTest('OtherTest', 'function testUserSignsIn() ' . Codecept::PASS . ' #[C\DataProvider("rows")] function testData($x) { $this->assertTrue($x); } static function rows() { return ["x" => [true], "x#1" => [true]]; }');
        $I->writeTest('ThirdTest', 'function testSignsIn() ' . Codecept::PASS);
        $I->writeProjectFile('tests/Unit/pay.feature', "Feature: Pay\n Scenario: Fixes bug #12\n Scenario: mail to a@b.c\n Scenario: other\n");
        $I->runCodecept('run', ...$example[0]);
        $I->seeInOutput("OK ($example[1] test");
    }

    #[Examples('tests/Unit/ATest.php', 'tests/Unit/BTest.php')]
    #[Examples('Unit:testA', 'BTest')]
    public function refusesTestsBehindAPath(CliTester $I, Example $example): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        foreach (['ATest', 'BTest'] as $class) {
            $I->writeTest($class, 'function testA() ' . Codecept::PASS);
        }
        $I->runCodecept('run', ...$example);
        $I->seeFailure();
        $I->seeInOutput("'$example[1]' can only be given after the name of a suite, not after $example[0]");
    }

    public function rerunsAllDependenciesOfFailedTests(CliTester $I): void
    {
        $I->amInAProject("extensions: {enabled: [Codeception\\Extension\\RunFailed]}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testA() { $this->assertTrue(true); } function testB() ' . Codecept::PASS . ' /** @depends testA */ function testC() ' . Codecept::PASS . ' #[Codeception\Attribute\Depends("testC", "testB")] function testD() { $this->fail(); } function testE() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->runCodecept('run', '-g', 'failed');
        $I->seeInOutput('Tests: 4, Assertions: 3, Failures: 1.');
    }

    public function warnsOnlyAboutUnknownEnvironments(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {env: {phone: {}, chrome: {}}}}');
        $I->writeTest('ATest', '/** @env phone, chrome */ function testA() ' . Codecept::PASS . ' /** @env mars */ function testB() ' . Codecept::PASS);
        $I->runCodecept('run', '--env', 'phone,chrome');
        $I->seeInOutput('OK (1 test');
        $I->seeInOutput('Environment mars was not configured');
        $I->dontSeeInOutput('Environment phone was not configured');
    }

    public function findsTheSuiteBehindALink(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS, '../real');
        $I->writeProjectFile('tests/.gitkeep', '');
        $I->linkProjectFile('real', 'tests/Unit');
        $I->runCodecept('run', 'real/ATest.php');
        $I->seeInOutput('OK (1 test');
    }

    public function readsGroupFilesOfSeveralDirectories(CliTester $I): void
    {
        $I->amInAProject("groups: {part_*: 'parts/*/part_*'}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS . ' function testB() ' . Codecept::PASS . ' function testC() ' . Codecept::PASS);
        $I->writeProjectFile('parts/a/part_1', 'tests/Unit/ATest.php:testA');
        $I->writeProjectFile('parts/b/part_2', 'tests/Unit/ATest.php:testB');
        $I->runCodecept('run', '-g', 'part_1', '-g', 'part_2');
        $I->seeInOutput('OK (2 tests');
    }

    #[Examples('Shop\Unit\ATest')]
    #[Examples('unit\ATest:testA')]
    #[Examples('Shop\\\\Unit\\\\ATest:testA')]
    public function filtersByTheNameOfAClass(CliTester $I, Example $example): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        foreach (['Shop', 'Other'] as $namespace) {
            $I->writeProjectFile("tests/Unit/$namespace/ATest.php", "<?php namespace $namespace\\" . ($namespace === 'Shop' ? 'Unit' : 'Web') . '; class ATest extends \PHPUnit\Framework\TestCase { function testA() ' . Codecept::PASS . ' }');
        }
        $I->runCodecept('run', '--filter', $example[0]);
        $I->seeInOutput('OK (1 test');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Tests\Support\CliTester;
use Tests\Support\Helper\Codecept;

final class ConfigurationCest
{
    public function survivesAnotherDirectory(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('app/codeception.yml', "paths: {output: out}\nbootstrap: boot.php\ninclude: [part]\nsuites: {Unit: {}}");
        $I->writeProjectFile('app/tests/boot.php', '<?php chdir(__DIR__);');
        $I->writeProjectFile('app/tests/Unit/MoveCest.php', '<?php class MoveCest { function moves() { chdir(sys_get_temp_dir()); } }');
        $I->writeProjectFile('app/part/codeception.yml', 'suites: {Unit: {}}');
        $I->writeProjectFile('app/part/tests/Unit/PartCest.php', '<?php class PartCest { function runs() {} }');
        $I->runCodecept('run', '-c', 'app', '-o', 'settings: shuffle: false');
        $I->seeSuccess();
        $I->seeInOutput('OK (2 tests');
    }

    public function noticesThatTheBootstrapFileExits(CliTester $I): void
    {
        $I->amInAProject("bootstrap: boot.php\nsuites: {Unit: {}}");
        $I->writeProjectFile('tests/boot.php', '<?php exit;');
        $I->runCodecept('run');
        $I->seeExitCode(125);
        $I->seeInOutput('The bootstrap file has ended the process');
    }

    public function givesModulesOnlyTheSettingsOfTheirEnvironment(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('codeception.yml', "paths: {output: out}\nbootstrap: ../classes.php\nsuites: {Unit: {modules: {enabled: [{Shows: {dsn: local, dump: yes}}]}, env: {staging: {modules: {enabled: [{Shows: {dsn: staging}}]}}}}}");
        $I->writeProjectFile('classes.php', '<?php class Shows extends Codeception\Module { protected array $config = ["dump" => null]; function _beforeSuite($s = []) { echo json_encode($this->config); } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '--env', 'staging');
        $I->seeInOutput('"dsn":"staging"');
        $I->dontSeeInOutput('"dump":true');
        $I->seeInOutput('"dump":null');
    }

    #[Examples('--filter=test(', 'Invalid filter `test(`')]
    #[Examples('--fail-fast=0', '--fail-fast takes the number of failures')]
    #[Examples('--fail-fast=abc', '--fail-fast takes the number of failures')]
    public function explainsInvalidOptions(CliTester $I, Example $example): void
    {
        $I->runCodecept('run', 'Unit', $example[0]);
        $I->seeFailure();
        $I->seeInOutput($example[1]);
    }

    public function missesNoProject(CliTester $I): void
    {
        $I->amInAProject("include: [packs/*]\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        foreach (['one' => Codecept::PASS, 'two' => '{ $this->fail(); }'] as $name => $body) {
            $I->writeProjectFile("packs/$name/codeception.yml", 'suites: {Unit: {}}');
            $I->writeProjectFile("packs/$name/tests/Unit/{$name}Test.php", "<?php class {$name}Test extends PHPUnit\\Framework\\TestCase { function testIt() $body }");
        }
        $I->runCodecept('run', 'packs');
        $I->seeInOutput('Tests: 2, Assertions: 1, Failures: 1.');
        $I->runCodecept('run', 'Unit,packs/one::Typo');
        $I->seeFailure();
        $I->seeInOutput("Suite 'packs/one::Typo' could not be found");
    }

    public function readsFilesWithWindowsLineEndings(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/CrlfTest.php', str_replace("\n", "\r\n", '<?php class CrlfTest extends PHPUnit\Framework\TestCase {
            function testA() { $this->assertTrue(true); return 5; }
            /**
             * @depends testA
             */
            function testB($x) { $this->assertSame(5, $x); }
            /**
             * @dataProvider data
             */
            function testC($x) { $this->assertTrue($x); }
            static function data() { return [[true]]; } }'));
        $I->runCodecept('run', 'Unit', 'CrlfTest');
        $I->seeInOutput('OK (3 tests, 3 assertions)');
    }

    public function keepsPlaceholdersOfDirectoriesWhenItCleansUp(CliTester $I): void
    {
        $I->amInAProject('suites: {}');
        $I->writeProjectFile('out/debug/.gitkeep', '');
        $I->writeProjectFile('out/debug/deep/file', '');
        $I->runCodecept('clean');
        $I->grabProjectFile('out/debug/.gitkeep');
        $I->dontSeeProjectFile('out/debug/deep');
    }

    public function enablesExtensionsForAnEnvironment(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {env: {traced: {extensions: {enabled: [Tracer]}}}}}');
        $I->writeProjectFile('Tracer.php', '<?php class Tracer extends Codeception\Extension { static $events = ["test.fail.vip" => "note"]; function note() { echo "[vip failed]"; } }');
        $I->willAutoload('Tracer', 'Tracer.php');
        $I->writeTest('ATest', '/** @group vip */ function testA() { $this->fail(); }');
        $I->runCodecept('run', '--env', 'traced');
        $I->seeInOutput('[vip failed]');
        $I->runCodecept('run');
        $I->dontSeeInOutput('[vip failed]');
    }

    #[Examples('settings: {report_useless_tests: true}', 'report_useless_tests => true')]
    #[Examples('modules: config: Db: {user: root, pass: x}', "      user => root\n      pass => x")]
    #[Examples('modules: config: Db: dsn: "mysql: a"', 'dsn => mysql: a')]
    #[Examples('extensions: config: Some: [{a: 1}, {b: 2}]', "        a => 1\n")]
    #[Examples('settings: limit: !php/const PHP_INT_MAX', 'limit => ' . PHP_INT_MAX)]
    public function overridesWithAnyYaml(CliTester $I, Example $example): void
    {
        $I->runCodecept('config:validate', '-o', $example[0]);
        $I->seeSuccess();
        $I->seeInOutput($example[1]);
    }

    public function overridesNoVariablesOfTheEnvironment(CliTester $I): void
    {
        $I->amInAProject("params: [.env]\nsuites: {Unit: {}}");
        $I->writeProjectFile('.env', "OWN=file\nOTHER=file");
        $I->writeTest('ATest', 'function testA() { $this->assertSame("variable", $_SERVER["OWN"]); $this->assertSame("file", $_SERVER["OTHER"]); }');
        $I->haveVariable('OWN', 'variable');
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test, 2 assertions)');
    }

    public function warnsAboutEmptyProvidersAndMissingBootstrapFiles(CliTester $I): void
    {
        $I->amInAProject("settings: {bootstrap: missing.php}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', '/** @dataProvider none */ function testA($x) {} static function none() { return []; } function testB() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 2, Assertions: 1, Errors: 1.');
        $I->seeInOutput('Data providers returned nothing');
        $I->seeInOutput("doesn't exist");
        $I->dontSeeInOutput('2x');
        $I->runCodecept('run', '-o', 'suites: Unit: path: missing');
        $I->seeFailure();
        $I->seeInOutput('of the suite does not exist');
    }

    public function findsTheConfigurationAfterADirectoryChange(CliTester $I): void
    {
        $I->amInAProject("bootstrap: boot.php\nsuites: {Unit: {}}");
        $I->writeProjectFile('tests/boot.php', '<?php chdir(sys_get_temp_dir());');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '-c', '.');
        $I->seeInOutput('OK (1 test');
    }

    public function appliesTheMemoryLimit(CliTester $I): void
    {
        $I->amInAProject("settings: {memory_limit: 300M}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testA() { $this->assertSame("300M", ini_get("memory_limit")); }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test');
    }

    public function readsEmptyParameters(CliTester $I): void
    {
        $I->amInAProject("params: [params.php]\nbootstrap: ../classes.php\nsuites: {Unit: {modules: {enabled: [{Shows: {none: %NONE%, tilde: %TILDE%, quoted: %QUOTED%, dash: %DASH%, text: %TEXT%, number: %NUMBER%}}]}}}");
        $I->writeProjectFile('params.php', '<?php return ["NONE" => "", "TILDE" => "~", "QUOTED" => "\"12\"", "DASH" => "-", "TEXT" => "a: b", "NUMBER" => "12"];');
        $I->writeProjectFile('classes.php', '<?php class Shows extends Codeception\Module { function _initialize() { echo json_encode($this->config); } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeInOutput('{"none":null,"tilde":null,"quoted":"12","dash":"-","text":"a: b","number":12}');
    }

    public function keepsActorsOfProjectsApart(CliTester $I): void
    {
        $actor = '%s class WebTester extends \Codeception\Actor { use _generated\WebTesterActions; /** @Given I buy */ function buy() { echo "[%s]"; } }';
        $I->amInAnEmptyProject();
        $I->writeProjectFile('codeception.yml', "paths: {output: out, support: tests/Support}\ninclude: [app]\nsuites: {Web: {actor: WebTester}}");
        $I->writeProjectFile('app/codeception.yml', "namespace: App\npaths: {support: tests/Support}\nsuites: {Web: {actor: WebTester}}");
        foreach (['' => ['<?php', 'root'], 'app/' => ['<?php namespace App;', 'app']] as $directory => $values) {
            $I->writeProjectFile("{$directory}tests/Support/WebTester.php", vsprintf($actor, $values));
            $I->writeProjectFile("{$directory}tests/Web/shop.feature", "Feature: shop\n Scenario: buy\n  Given I buy\n");
        }
        foreach ([[], ['tests']] as $arguments) {
            $I->runCodecept('run', ...$arguments);
            $I->seeInOutput('[root]');
            $I->seeInOutput('[app]');
        }
        $I->runCodecept('run', 'app/tests');
        $I->seeInOutput('[app]');
        $I->dontSeeInOutput('[root]');
    }

    public function loadsTheBootstrapFileOfTheSuiteFirst(CliTester $I): void
    {
        $I->amInAProject("settings: {bootstrap: boot.php}\nsuites: {Unit: {}, Api: {}}");
        $I->writeProjectFile('tests/boot.php', '<?php echo "[common]";');
        $I->writeProjectFile('tests/Unit/boot.php', '<?php echo "[unit]";');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->writeTest('BTest', 'function testB() ' . Codecept::PASS, 'Api');
        $I->runCodecept('run', 'Unit');
        $I->seeInOutput('[unit]');
        $I->dontSeeInOutput('[common]');
        $I->runCodecept('run', 'Api');
        $I->seeInOutput('[common]');
    }

    public function cleansUpWithoutFollowingLinks(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('precious/file.txt', 'keep me');
        $I->writeProjectFile('out/old.txt', '');
        $I->writeProjectFile('out/deep/old.txt', '');
        $I->linkProjectFile('precious', 'out/link');
        $I->linkProjectFile('precious', 'out/deep/link');
        $I->runCodecept('clean');
        $I->dontSeeProjectFile('out/old.txt');
        $I->assertSame('keep me', $I->grabProjectFile('precious/file.txt'));
    }

    public function loadsItsLibrariesBeforeTheOnesOfTheProject(CliTester $I): void
    {
        $I->amInAProject("bootstrap: boot.php\nsuites: {Unit: {}}");
        $I->writeProjectFile('tests/boot.php', '<?php spl_autoload_register(static fn(string $class) => str_starts_with($class, "Symfony\Component\Console\Command\Command") && exit("another version"), true, true);');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test');
    }

    public function showsValuesAsTheyAre(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {body: "<info>hello</info>"}}');
        $I->runCodecept('config:validate', 'Unit');
        $I->seeInOutput('body => <info>hello</info>');
    }

    public function readsAnotherConfigurationFile(CliTester $I): void
    {
        $I->writeProjectFile('other.yml', "support_namespace: Support\npaths: {support: tests/Support}\nsuites: {Other: {path: Other}}");
        $I->writeProjectFile('tests/Other/OtherCest.php', '<?php class OtherCest { function a() {} }');
        $I->runCodecept('run', 'Other', '-c', 'other.yml');
        $I->seeInOutput('OK (1 test');
    }

    public function overridesEnvironments(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {env: {slow: {modules: {enabled: [Shows], config: {Shows: {n: 1}}}}}}}");
        $I->writeProjectFile('classes.php', '<?php class Shows extends Codeception\Module { function _initialize() { echo json_encode($this->config); } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', '--env', 'slow', '-o', 'env: slow: modules: config: Shows: n: 2');
        $I->seeInOutput('{"n":2}');
    }

    public function acceptsDotsInNamesOfSuites(CliTester $I): void
    {
        $I->amInAProject('');
        $I->writeProjectFile('tests/unit.slow.suite.yml', 'path: .');
        $I->writeProjectFile('tests/ATest.php', '<?php class ATest extends PHPUnit\Framework\TestCase { function testA() ' . Codecept::PASS . ' }');
        $I->runCodecept('run', 'unit.slow');
        $I->seeInOutput('OK (1 test');
    }

    public function needsNoSuitesNextToIncludedProjects(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('codeception.yml', "paths: {output: out}\ninclude: [app]");
        $I->writeProjectFile('app/codeception.yml', 'suites: {Unit: {}}');
        $I->runCodecept('config:validate');
        $I->seeSuccess();
        $I->dontSeeInOutput('no suites found');
    }

    public function tellsWhereTheYamlIsWrong(CliTester $I): void
    {
        $I->writeProjectFile('codeception.yml', "settings:\n    silent: false\n    coloe\n    output: false\n");
        $I->runCodecept('config:validate');
        $I->seeFailure();
        $I->seeInOutput('Unable to parse at line 3');
    }

    public function validatesASuiteWithOverrides(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit.suite.yml', "actor: UnitTester\nmodules: {enabled: [Asserts], config: {Db: {one: suite, two: suite}}}");
        $I->runCodecept('config:validate', 'Unit', '-o', 'modules: config: Db: one: override');
        $I->seeSuccess();
        $I->seeInOutput('one => override');
        $I->seeInOutput('two => suite');
    }

    public function refusesModulesInConflict(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {modules: {enabled: [\\Rival, Asserts]}}}");
        $I->writeProjectFile('classes.php', '<?php class Rival extends Codeception\Module implements Codeception\Lib\Interfaces\ConflictsWithModule { function _conflicts(): string { return "Asserts"; } }');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('conflicts with');
    }

    public function refusesModulesOfTheSameName(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {modules: {enabled: [Asserts, \\Asserts]}}}");
        $I->writeProjectFile('classes.php', '<?php class Asserts extends Codeception\Module {}');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('both have the same name');
    }

    #[Examples('-q')]
    #[Examples('--silent')]
    public function tellsWhatIsWrongEvenIfSilent(CliTester $I, Example $example): void
    {
        $I->runCodecept('config:validate', 'Typo', $example[0]);
        $I->seeInOutput("Suite 'Typo' could not be found");
        $I->writeProjectFile('codeception.yml', 'paths: {');
        $I->runCodecept('build', $example[0]);
        $I->seeInOutput('Error loading Yaml config');
    }

    public function findsClassesNextToTheTests(CliTester $I): void
    {
        $I->amInAProject("namespace: Shop\nsuites: {Unit: {}}");
        $I->writeProjectFile('tests/Unit/Base.php', '<?php namespace Shop\Unit; abstract class Base extends \PHPUnit\Framework\TestCase { function testA() { $this->assertTrue(true); } }');
        $I->writeProjectFile('tests/Unit/ATest.php', '<?php namespace Shop\Unit; class ATest extends Base {}');
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test');
    }

    public function goesOnWithoutTheFileThatItExtends(CliTester $I): void
    {
        $I->amInAProject("extends: local.yml\ninclude: [part]\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->writeProjectFile('part/codeception.yml', "extends: base.yml\nsuites: {Unit: {}}");
        $I->writeProjectFile('part/base.yml', 'extends: gone.yml');
        $I->writeProjectFile('part/tests/Unit/PartCest.php', '<?php class PartCest { function runs() {} }');
        $I->runCodecept('run', '-c', '.', '-o', 'settings: shuffle: false');
        $I->seeSuccess();
        $I->seeInOutput('OK (2 tests');
        $I->assertSame(1, substr_count($I->grabOutput(), 'WARNING: Configuration file local.yml does not exist'));
        $I->assertSame(1, substr_count($I->grabOutput(), 'WARNING: Configuration file gone.yml does not exist'));
        $I->dontSeeInOutput('x WARNING');
    }

    public function needsTheBootstrapFileOfASuite(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {bootstrap: missing.php}}');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput("/tests/Unit/missing.php can't be loaded");
    }
}

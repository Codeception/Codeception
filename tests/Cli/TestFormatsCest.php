<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Tests\Support\CliTester;
use Tests\Support\Helper\Codecept;

final class TestFormatsCest
{
    #[Examples('As a user manager', 'manager')]
    #[Examples('As a user', 'user')]
    #[Examples('As an employé', 'employee')]
    public function choosesContextsByRole(CliTester $I, Example $example): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('codeception.yml', "paths: {output: out}\nbootstrap: ../classes.php\nsuites: {Unit: {gherkin: {contexts: {role: {user: [UserSteps], 'user manager': [ManagerSteps], 'employé': [EmployeeSteps]}}}}}");
        $I->writeProjectFile('classes.php', '<?php ' . implode(' ', array_map(static fn(string $name) => "class {$name}Steps { /** @Given I log in */ function login() { echo '[" . strtolower($name) . "]'; } }", ['User', 'Manager', 'Employee'])));
        $I->writeProjectFile('tests/Unit/a.feature', "Feature: Roles\n  $example[0]\n\n  Scenario: Log in\n    Given I log in\n");
        $I->runCodecept('run');
        $I->seeInOutput("[$example[1]]");
        $I->seeInOutput('OK (1 test');
    }

    public function runsCestsWithMagicMethods(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/MagicCest.php', '<?php class MagicCest { function __call($n, $a) { throw new Exception($n); } function passes() {} }');
        $I->runCodecept('run', 'Unit', 'MagicCest');
        $I->seeInOutput('OK (1 test');
    }

    public function tearsClassesDownWhenItStops(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'static function tearDownAfterClass(): void { echo "torn down"; } function testFails() { $this->fail(); } function testNever() ' . Codecept::PASS);
        $I->runCodecept('run', '--fail-fast');
        $I->seeInOutput('torn down');

        $I->writeTest('ATest', 'static function tearDownAfterClass(): void { throw new Exception("still open"); } function testA() ' . Codecept::PASS);
        $I->writeTest('BTest', 'function testB() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('Tests: 2, Assertions: 2, Errors: 1.');
        $I->seeInOutput('still open');
    }

    public function callsMarkedMethodsAroundAClass(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', '
            #[PHPUnit\Framework\Attributes\BeforeClass] static function first() { echo "[first]"; }
            static function setUpBeforeClass(): void { echo "[set up]"; }
            static function tearDownAfterClass(): void { echo "[tear down]"; }
            /** @afterClass */ static function last() { echo "[last]"; }
            function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->assertMatchesRegularExpression('~\[first\]\[set up\].*\[tear down\]\[last\]~s', $I->grabOutput());
    }

    public function requiresAllDataSetsOfADependency(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', '/** @dataProvider data */ function testA($x) { $this->assertTrue($x); } static function data() { return [[false], [true]]; } /** @depends testA */ function testB() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 3, Assertions: 2, Failures: 1, Skipped: 1.');
    }

    public function setsTheTesterNextToOtherProperties(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/PropertyTest.php', '<?php class PropertyTest extends Codeception\Test\Unit { private $unitTester = null; protected Support\UnitTester $tester; function testIt() { $this->assertNotNull($this->tester); $this->assertNull($this->unitTester); } }');
        $I->runCodecept('run', 'Unit', 'PropertyTest');
        $I->seeInOutput('OK (1 test, 2 assertions)');
    }

    public function findsStepsWhosePatternEndsTheComment(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('codeception.yml', "paths: {output: out}\nsupport_namespace: Support\nbootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Total]}}}");
        $I->writeProjectFile('classes.php', '<?php class Total extends Codeception\Module { /** @Then /^the total is (\d+)$/ */ function total($n) { $this->assertSame("5", $n); } #[Override] function _initialize() {} }');
        $I->writeProjectFile('tests/Unit/a.feature', "Feature: Totals\n\n  Scenario: Sum\n    Then the total is 5\n");
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test');
    }

    public function leavesClassesAloneThatWereNotSetUp(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'static function setUpBeforeClass(): void { self::markTestSkipped("no server"); } static function tearDownAfterClass(): void { throw new Exception("nothing to close"); } function testA() {}');
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->seeInOutput('Skipped: 1');
    }

    public function readsNamedArgumentsOfAttributes(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', '
            #[PHPUnit\Framework\Attributes\DataProvider(validateArgumentCount: false, methodName: "rows")] function testA($x) { $this->assertTrue($x); }
            #[PHPUnit\Framework\Attributes\DataProviderExternal(methodName: "rows", className: self::class)] function testB($x) { $this->assertTrue($x); }
            static function rows() { return [[true]]; }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (2 tests, 2 assertions)');
    }

    public function tearsDownEachClass(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        foreach (['ATest', 'BTest'] as $class) {
            $I->writeTest($class, "static function tearDownAfterClass(): void { echo '[$class]'; throw new Exception('open'); } function testA() " . Codecept::PASS);
        }
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('[ATest]');
        $I->seeInOutput('[BTest]');
    }

    public function clonesResultsOfDependencies(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'private static $made; function testA() { $this->assertTrue(true); self::$made = new stdClass(); self::$made->part = new stdClass(); return self::$made; }
            #[PHPUnit\Framework\Attributes\DependsUsingDeepClone("testA")] function testB($x) { $this->assertNotSame(self::$made->part, $x->part); }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (2 tests, 2 assertions)');
    }

    public function runsDataSetsOfTheSameName(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', '#[C\DataProvider("one"), C\DataProvider("two")] function testA($x) { $this->assertTrue($x); }
            static function one() { return ["a" => [false]]; } static function two() { return ["a" => [true]]; }');
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 2, Assertions: 2, Failures: 1.');
    }

    public function readsAnnotationsOfCeptsOnlyFromComments(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {actor: UnitTester}}');
        $I->writeProjectFile('tests/Unit/ACept.php', '<?php $I = new UnitTester($scenario); $I->comment("hello @skip this"); throw new Exception("has run");');
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('has run');
    }

    public function ordersMethodsOfClassesLikePhpunit(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $methods = '';
        foreach (['high' => '(priority: 9)', 'low' => '(-1)', 'plain' => ''] as $name => $priority) {
            $methods .= "#[PHPUnit\\Framework\\Attributes\\BeforeClass$priority] static function $name() { echo '[$name]'; } ";
        }
        $I->writeTest('ATest', $methods . 'static function setUpBeforeClass(): void { echo "[own]"; } function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeInOutput('[high][plain][own][low]');
    }

    public function findsPrivateDataProvidersOfParents(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/BaseCest.php', '<?php abstract class BaseCest { private function rows() { return [[1], [2]]; } #[Codeception\Attribute\DataProvider("rows")] public function tries(Codeception\Example $e) {} }');
        $I->writeProjectFile('tests/Unit/ProvCest.php', '<?php require_once "BaseCest.php"; class ProvCest extends BaseCest {}');
        $I->runCodecept('run');
        $I->seeInOutput('OK (2 tests');
    }

    public function preparesUnitTestsBeforeTheirBaseClassGoesOn(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/ATest.php', '<?php class ATest extends Codeception\Test\Unit {
            function _setUp() { parent::_setUp(); file_put_contents("order", "[after parent]", FILE_APPEND); } function _before() { file_put_contents("order", "[before]", FILE_APPEND); } function _after() { file_put_contents("order", "[after]", FILE_APPEND); }
            function _tearDown() { file_put_contents("order", "[tear down]", FILE_APPEND); parent::_tearDown(); } function testA() ' . Codecept::PASS . ' }');
        $I->runCodecept('run');
        $I->assertSame('[before][after parent][tear down][after]', $I->grabProjectFile('order'));
    }

    public function preparesTestsWithAnnotationsAndAttributes(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { protected function one() { echo "[one]"; } protected function two() { echo "[two]"; } /** @prepare one */ #[Codeception\Attribute\Prepare("two")] function a() {} }');
        $I->runCodecept('run');
        $I->seeInOutput('[two][one]');
    }

    public function executesNoCodeInADryRun(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {actor: UnitTester}}');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a($I) { $I->execute(function () { touch(codecept_root_dir("executed")); }); $I->comment("goes on"); } }');
        $I->runCodecept('dry-run', 'Unit');
        $I->seeInOutput('goes on');
        $I->dontSeeProjectFile('executed');
    }
}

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
        $I->writeProjectFile('codeception.yml', "paths: {output: out}\nbootstrap: ../classes.php\nsuites: {Unit: {gherkin: {contexts: {default: [DefaultSteps], role: {user: [UserSteps], 'user manager': [ManagerSteps], 'employé': [EmployeeSteps]}}}}}");
        $I->writeProjectFile('classes.php', '<?php ' . implode(' ', array_map(static fn(string $name) => "class {$name}Steps { /** @Given I log in */ function login() { echo '[" . strtolower($name) . "]'; } }", ['Default', 'User', 'Manager', 'Employee'])));
        $I->writeProjectFile('tests/Unit/a.feature', "Feature: Roles\n  $example[0]\n\n  Scenario: Log in\n    Given I log in\n");
        $I->runCodecept('run');
        $I->seeInOutput("[$example[1]]");
        $I->seeInOutput('OK (1 test');
    }

    public function loadsEveryClassOfAFile(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $class = 'class SameTest extends \PHPUnit\Framework\TestCase { function testIt() ' . Codecept::PASS . ' }';
        $I->writeProjectFile('tests/Unit/ManyTest.php', "<?php namespace A { $class } namespace B { $class }");
        $I->writeProjectFile('tests/Unit/ManyCest.php', '<?php class OneCest { function a() {} } class TwoCest { function b() {} }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (4 tests');
    }

    public function noticesTestCasesThatCannotBeCreated(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'private $url = MISSING_URL; function testA() ' . Codecept::PASS);
        $I->writeTest('BTest', 'function testB() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('ATest.php');
        $I->seeInOutput('Undefined constant "MISSING_URL"');
        $I->dontSeeInOutput('BTest: B');
    }

    public function loadsContextsWithoutFeatures(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {gherkin: {contexts: {path: contexts}}}}');
        $I->writeProjectFile('contexts/Broken.php', '<?php class {');
        $I->willAutoload('Broken', 'contexts/Broken.php');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('ParseError');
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
            #[C\BeforeClass] static function begin() { echo "[begin]"; }
            #[C\AfterClass] static function end() { echo "[end]"; }
            #[PHPUnit\Framework\Attributes\BeforeClass] static function first() { echo "[first]"; }
            static function setUpBeforeClass(): void { echo "[set up]"; }
            static function tearDownAfterClass(): void { echo "[tear down]"; }
            /** @afterClass */ static function last() { echo "[last]"; }
            function testA() ' . Codecept::PASS);
        $I->writeProjectFile('tests/Unit/BTest.php', '<?php class BTest extends Codeception\Test\Unit { static function _setUpBeforeClass() { echo "[old up]"; } static function _tearDownAfterClass() { echo "[old down]"; } /** @beforeClass */ static function early() { echo "[early]"; } function testB() ' . Codecept::PASS . ' }');
        $I->runCodecept('run');
        $I->assertMatchesRegularExpression('~\[first\].*\[set up\].*\[tear down\].*\[last\]~s', $I->grabOutput());
        $I->assertMatchesRegularExpression('~\[early\]\[old up\].*\[old down\]~s', $I->grabOutput());
        $I->assertMatchesRegularExpression('~\[begin\].*\[set up\].*\[tear down\].*\[end\]~s', $I->grabOutput());
    }

    public function requiresAllDataSetsOfADependency(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', '/** @dataProvider data */ function testA($x) { $this->assertTrue($x); } static function data() { return [[false], [true]]; } /** @depends testA */ function testB() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 3, Assertions: 2, Failures: 1, Skipped: 1.');
        $I->writeProjectFile('tests/Unit/ATest.php', str_replace('[false]', '[true]', $I->grabProjectFile('tests/Unit/ATest.php')));
        $I->runCodecept('run');
        $I->seeInOutput('OK (3 tests');
    }

    public function setsTheTesterNextToOtherProperties(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/PropertyTest.php', '<?php class PropertyTest extends Codeception\Test\Unit { private $unitTester = null; protected Support\UnitTester $tester; function testIt() { $this->assertNotNull($this->tester); $this->assertNull($this->unitTester); } }');
        $I->writeProjectFile('tests/Unit/OtherTest.php', '<?php class OtherTest extends Codeception\Test\Unit { private $unitTester = null; function testIt() { $this->assertNull($this->unitTester); } }');
        $I->runCodecept('run', 'Unit', '--filter', 'PropertyTest|OtherTest');
        $I->seeInOutput('OK (2 tests, 3 assertions)');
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
        $I->writeTest('BTest', 'function testA() { $this->assertTrue(true); return [new ArrayObject([1])]; }
            #[PHPUnit\Framework\Attributes\DependsUsingDeepClone("testA")] function testB($x) { $x[0]->append(2); $this->assertCount(2, $x[0]); }
            #[PHPUnit\Framework\Attributes\DependsUsingDeepClone("testA")] function testC($x) { $this->assertCount(1, $x[0]); }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (5 tests, 5 assertions)');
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

    public function readsEveryKindOfDataAndDependency(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/DataTest.php', <<<'PHP'
            <?php
            use PHPUnit\Framework\Attributes as P;
            final class DataTest extends PHPUnit\Framework\TestCase {
                #[P\TestWithJson('[1, {"a": 2}]')] #[P\TestWithJson('[1, {"a": 2}]', 'json')] #[P\TestWith([1, ['a' => 2]], 'json')] #[P\TestWith([1, ['a' => 2]], name: 'array')]
                function testData($one, $two) { $this->assertSame([1, ['a' => 2]], [$one, $two]); }
                #[P\Ticket('T-1')] function testTicket() { $this->assertTrue(true); }
                #[P\DependsOnClass(ZFineTest::class)] function testAfterFine() { $this->assertTrue(ZFineTest::$hasRun); }
                #[P\DependsOnClassUsingDeepClone(ZFailingTest::class)] function testDeep() { $this->assertTrue(true); }
                #[P\DependsOnClassUsingShallowClone(ZFailingTest::class)] function testShallow() { $this->assertTrue(true); }
                #[P\DependsOnClass(ZFailingTest::class)] function testAfterFailing() { $this->assertTrue(true); }
                /** @depends ZFineTest::class */ function testAfterAnnotated() { $this->assertTrue(ZFineTest::$hasRun); }
            }
            PHP);
        $I->writeTest('ZFineTest', 'static $hasRun = false; function testA() { self::$hasRun = true; $this->assertTrue(true); } protected function testers() {}');
        $I->writeTest('ZFailingTest', 'function testA() ' . Codecept::PASS . ' function testB() { $this->fail(); }');
        $I->runCodecept('run', '-v');
        foreach (['Tests: 13, Assertions: 9, Failures: 1, Skipped: 3.', '| #0', '| "json"', '| "array"', 'This test depends on ZFailingTest:testB to pass'] as $text) {
            $I->seeInOutput($text);
        }
        $I->runCodecept('run', '-g', 'T-1');
        $I->seeInOutput('OK (1 test,');
    }

    public function skipsBeforeAnythingUnavailableIsUsed(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/ATest.php', '<?php #[PHPUnit\Framework\Attributes\RequiresPhpExtension("missing")] class ATest extends PHPUnit\Framework\TestCase {
            static function setUpBeforeClass(): void { throw new Exception("used"); }
            function testA() {}
        }');
        $I->writeTest('BTest', '#[PHPUnit\Framework\Attributes\RequiresPhpExtension("missing"), PHPUnit\Framework\Attributes\DataProvider("rows")] function testB($x) {} static function rows() { throw new Exception("used"); }');
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->seeInOutput('Tests: 2, Assertions: 0, Skipped: 2.');
    }

    public function restoresGlobalState(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/StateTest.php', <<<'PHP'
            <?php
            use PHPUnit\Framework\Attributes as P;
            class State { static $lost = 0; static $kept = 0; }
            #[P\BackupGlobals(true), P\BackupStaticProperties(true), P\ExcludeGlobalVariableFromBackup('kept'), P\ExcludeStaticPropertyFromBackup(State::class, 'kept')]
            final class StateTest extends PHPUnit\Framework\TestCase {
                function testA() { $GLOBALS['lost'] = $GLOBALS['kept'] = State::$lost = State::$kept = 1; $this->assertTrue(true); }
                /** @backupGlobals disabled */ function testB() { $this->assertSame([false, true, 0, 1], [isset($GLOBALS['lost']), isset($GLOBALS['kept']), State::$lost, State::$kept]); }
            }
            PHP);
        $I->runCodecept('run');
        $I->seeInOutput('OK (2 tests, 2 assertions)');
    }

    public function expectsDeprecations(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() { $this->expectUserDeprecationMessage("old"); @trigger_error("old", E_USER_DEPRECATED); }
            function testB() { $this->expectUserDeprecationMessage("old"); }');
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 2, Assertions: 2, Failures: 1.');
    }

    public function ignoresDeprecationsThatATestCaseIgnores(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/ATest.php', <<<'PHP'
            <?php
            use PHPUnit\Framework\Attributes as P;
            class ATest extends PHPUnit\Framework\TestCase {
                private function deprecate(string ...$messages) { foreach ($messages as $message) { trigger_error($message, E_USER_DEPRECATED); } $this->assertTrue(true); }
                #[P\IgnoreDeprecations] function testAll() { $this->deprecate('hidden 1'); }
                #[P\IgnoreDeprecations('^hidden|2{2}$')] function testSome() { $this->deprecate('hidden 2', 'not shown 22'); }
                #[P\IgnoreDeprecations] function testExpected() { $this->expectUserDeprecationMessage('hidden 3'); $this->deprecate('hidden 3'); }
            }
            PHP);
        $I->writeProjectFile('tests/Unit/BTest.php', <<<'PHP'
            <?php
            #[PHPUnit\Framework\Attributes\IgnoreDeprecations]
            class BTest extends PHPUnit\Framework\TestCase {
                static function setUpBeforeClass(): void { trigger_error('hidden 4', E_USER_DEPRECATED); }
                protected function setUp(): void { trigger_error('hidden 5', E_USER_DEPRECATED); }
                #[PHPUnit\Framework\Attributes\IgnoreDeprecations('other')] function testClass() { trigger_error('hidden 6', E_USER_DEPRECATED); $this->assertTrue(true); }
            }
            PHP);
        $I->runCodecept('run');
        $I->seeInOutput('OK (4 tests, 5 assertions)');
        $I->dontSeeInOutput('DEPRECATION');
        $I->runCodecept('run', '-o', 'settings: convert_deprecations_to_exceptions: true');
        $I->seeInOutput('OK (4 tests, 5 assertions)');
    }

    public function reportsDeprecationsThatATestCaseDoesNotIgnore(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', <<<'PHP'
            private function deprecate($message) { trigger_error($message, E_USER_DEPRECATED); $this->assertTrue(true); }
            #[PHPUnit\Framework\Attributes\IgnoreDeprecations('known')] function testOther() { $this->deprecate('shown 1'); }
            function testAfterwards() { $this->deprecate('shown 2'); }
            /** @ignoreDeprecations */ function testAnnotation() { $this->deprecate('shown 3'); }
            PHP);
        $I->runCodecept('run');
        $I->seeInOutput('OK (3 tests, 3 assertions)');
        foreach ([1, 2, 3] as $number) {
            $I->seeInOutput("DEPRECATION: shown $number");
        }
    }

    public function leavesErrorsToTestCasesWithoutErrorHandler(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', <<<'PHP'
            private static function handler() { $handler = set_error_handler(null); restore_error_handler(); return $handler; }
            #[PHPUnit\Framework\Attributes\WithoutErrorHandler] function testWithout() {
                $this->assertNull(self::handler());
                ini_set('display_errors', '0');
                trigger_error('careful', E_USER_WARNING);
                $this->assertSame('careful', error_get_last()['message']);
            }
            function testAfterwards() { $this->assertNotNull(self::handler()); trigger_error('reported', E_USER_WARNING); }
            PHP);
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 2, Assertions: 3, Errors: 1.');
        $I->seeInOutput('[Codeception\Exception\Warning] reported');
    }

    public function keepsHandlersThatWereThereBefore(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {bootstrap: ../bootstrap.php}}');
        $I->writeProjectFile('tests/bootstrap.php', '<?php set_error_handler(function ($level, $message) { echo "[handled $message]"; return true; });');
        $I->writeTest('ATest', '#[PHPUnit\Framework\Attributes\WithoutErrorHandler] function testA() { $this->expectOutputString("[handled it]"); trigger_error("it", E_USER_WARNING); }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }

    public function runsStaticMethodsOfTestCases(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'static function testA() { self::assertTrue(true); } #[PHPUnit\Framework\Attributes\Test, PHPUnit\Framework\Attributes\TestWith([1])] static function marked($x) { self::assertSame(1, $x); } static function other() {}');
        $I->runCodecept('run');
        $I->seeInOutput('OK (2 tests, 2 assertions)');
    }

    public function tellsThatMethodsOfTheClassHaveToBeStatic(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', '#[PHPUnit\Framework\Attributes\BeforeClass] function prepare() {} function testA() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('non static method ATest::prepare()');
    }

    public function readsTitlesOfCests(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/TitleCest.php', '<?php class TitleCest {
            function a($I) { $I->wantTo("check it"); }
            function b(Support\UnitTester $tester) { $tester->wantTo("be ignored"); }
            function c($I) { $title = "be ignored"; $I->wantTo($title); }
            #[Codeception\Attribute\Examples("x")] function d($I) { $I->wantTo("try values"); } }');
        $I->runCodecept('run', 'Unit', 'TitleCest');
        foreach (['Check it', 'B', 'C', 'Try values | "x"'] as $title) {
            $I->seeInOutput("✔ TitleCest: $title (");
        }
    }

    public function readsAnnotationsOfCests(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/OldCest.php', '<?php class OldCest {
            /**
             * @example ["a"]
             * @example { "name": "b" }
             * @example(name="c")
             */
            function examples($I, Codeception\Example $example) { $I->assertContains($example["name"] ?? $example[0], ["a", "b", "c"]); }
            /** @skip Out of order */ function skipped() { throw new Exception(); }
            /** @skip */ function skippedToo() { throw new Exception(); } }');
        $I->writeProjectFile('tests/Unit/LaterCest.php', '<?php /** @skip Annotated class */ class LaterCest { function a() { throw new Exception(); } }');
        $I->writeProjectFile('tests/Unit/NeverCest.php', '<?php #[Codeception\Attribute\Skip("Marked class")] class NeverCest { function a() { throw new Exception(); } }');
        $I->runCodecept('run', 'Unit', '--filter', 'OldCest|LaterCest|NeverCest', '-v');
        foreach (['Out of order', 'Annotated class', 'Marked class', 'Tests: 7, Assertions: 3, Skipped: 4.'] as $text) {
            $I->seeInOutput($text);
        }
    }

    public function acceptsSeveralValuesInAttributes(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/SeveralCest.php', '<?php use Codeception\Attribute as C; class SeveralCest { function one() { echo "[one]"; } function two() { echo "[two]"; } #[C\Before("one", "two"), C\Group("x", "y"), C\Env("mars", "staging")] function test() { echo "[test]"; } }');
        $I->runCodecept('run', 'Unit', '-g', 'y', '--env', 'staging');
        $I->seeInOutput('[one][two][test]');
    }

    #[Examples(['ATest:testB'], '[up][b][down]')]
    #[Examples(['--filter', 'testB'], '[up][b][down]')]
    #[Examples(['--shard', '2/2'], '[up][c0][c1][down]')]
    #[Examples(['ATest:testC#1'], '[up][c1][down]')]
    public function setsClassesUpForAnyOfTheirTests(CliTester $I, Example $example): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'private static function log($text) { file_put_contents("log", "[$text]", FILE_APPEND); }
            static function setUpBeforeClass(): void { self::log("up"); } static function tearDownAfterClass(): void { self::log("down"); }
            function testA() { self::log("a"); } function testB() { self::log("b"); } #[C\Examples(0), C\Examples(1)] function testC($n) { self::log("c$n"); }');
        $I->runCodecept('run', 'Unit', ...$example[0]);
        $I->assertSame($example[1], $I->grabProjectFile('log'));
    }

    public function clonesOnlyTheResultItself(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'private static $made; function testA() { $this->assertTrue(true); self::$made = new stdClass(); self::$made->part = new stdClass(); return self::$made; }
            #[PHPUnit\Framework\Attributes\DependsUsingShallowClone("testA")] function testB($x) { $this->assertNotSame(self::$made, $x); $this->assertSame(self::$made->part, $x->part); }
            #[PHPUnit\Framework\Attributes\DependsExternalUsingShallowClone(self::class, "testA")] function testC($x) { $this->assertNotSame(self::$made, $x); $this->assertSame(self::$made->part, $x->part); }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (3 tests, 5 assertions)');
    }

    public function readsTheAnnotationOfPhpunit(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', '/** @test */ function works() ' . Codecept::PASS);
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test,');
    }

    public function keepsDefaultsOfParameters(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {actor: UnitTester}}');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { protected function login(UnitTester $I, string $role = "admin") { echo "[$role]"; } #[Codeception\Attribute\Before("login")] function a(UnitTester $I, $scenario, $x = 5) { echo "[$x]", $scenario::class; } }');
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->seeInOutput('[admin][5]Codeception\Scenario');
    }

    public function readsExamplesOnlyWhereTheyBelong(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/ATest.php', "<?php /**\n * @example {\n *   documentation\n * }\n */ class ATest extends PHPUnit\Framework\TestCase { function testA() " . Codecept::PASS . ' }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test');
    }

    public function namesTheFileThatCannotBeLoaded(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/broken.php', '<?php nonsense(');
        $I->writeProjectFile('tests/Unit/database.php', "<?php\nthrow new PDOException('no database');");
        $messages = [
            'class ACest extends Missing {}' => ' on line 1' . "\n" . '[Error] Class "Missing" not found',
            'throw new LogicException("no database", 7);' => " on line 1\n[LogicException] no database",
            'class ACest {' => " on line 1\nUnclosed '{'",
            'class ACest { function __construct() { throw new LogicException("no database", 7); } function a() {} }' => "\n[LogicException] no database",
            'class ACest { #[PHPUnit\Framework\Attributes\TestWithJson("[1, 2")] function a() {} }' => "\n[JsonException] Syntax error",
        ];
        foreach ($messages as $code => $message) {
            $I->writeProjectFile('tests/Unit/ACest.php', "<?php $code");
            $I->runCodecept('run');
            $I->seeFailure();
            $I->seeInOutput("tests/Unit/ACest.php'$message");
        }
        foreach (['broken' => ["Unclosed '('", 1], 'database' => ['[PDOException] no database', 2]] as $file => [$message, $line]) {
            $I->writeProjectFile('tests/Unit/ACest.php', "<?php require '$file.php';");
            $I->runCodecept('run');
            $I->seeFailure();
            $I->seeInOutput("tests/Unit/ACest.php'\n$message");
            $I->seeInOutput("tests/Unit/$file.php:$line\n");
        }
    }

    public function tellsWhichMethodAroundATestIsMissing(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { #[Codeception\Attribute\Before("logn")] function a() {} #[Codeception\Attribute\After("clean")] function b() {} }');
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('Method logn() of #[Before] or #[After] does not exist in ACest');
        $I->seeInOutput('Method clean() of #[Before] or #[After] does not exist in ACest');
    }

    public function skipsTestsWithoutData(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', '#[C\DataProvider("none")] function testA($x) {} static function none() { return []; }');
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 1, Assertions: 0, Errors: 1.');
        if (method_exists(\PHPUnit\Framework\Attributes\DataProvider::class, 'skipWhenEmpty')) {
            $I->writeTest('ATest', '#[PHPUnit\Framework\Attributes\DataProvider("none", skipWhenEmpty: true)] function testA($x) {} #[PHPUnit\Framework\Attributes\DataProvider("none", true, true)] function testB($x) {} static function none() { return []; }');
            $I->runCodecept('run');
            $I->seeInOutput('Tests: 2, Assertions: 0, Skipped: 2.');
        }
    }
}

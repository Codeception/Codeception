<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Tests\Support\CliTester;
use Tests\Support\Helper\Codecept;

final class LifecycleCest
{
    private const string LOG = 'file_put_contents(codecept_output_dir("log"), "%s\n", FILE_APPEND);';

    public function _before(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('codeception.yml', <<<'YAML'
            paths: {output: out}
            support_namespace: Support
            bootstrap: classes.php
            extensions: {enabled: [Watcher, Vips]}
            suites:
                Unit:
                    path: Unit
                    actor: UnitTester
                    modules: {enabled: [\First, \Second]}
                    bootstrap: boot.php
            YAML);
        $I->writeProjectFile('tests/Unit/boot.php', '<?php ' . sprintf(self::LOG, 'bootstrap of the suite'));
        $hooks = '';
        foreach (['_beforeSuite' => 'array $s = []', '_afterSuite' => '', '_before' => 'Codeception\TestInterface $t', '_after' => 'Codeception\TestInterface $t', '_failed' => 'Codeception\TestInterface $t, Exception $e', '_beforeStep' => 'Codeception\Step $s', '_afterStep' => 'Codeception\Step $s'] as $hook => $parameters) {
            $hooks .= "public function $hook($parameters) { " . sprintf(self::LOG, '{$this->_getName()}: ' . $hook . ($hook === '_failed' ? ' {$e->getMessage()}' : '')) . ' } ';
        }
        $hooks .= 'public function _initialize() { ' . sprintf(self::LOG, '{$this->_getName()}: _initialize') . ' } ';
        $events = $handlers = '';
        foreach (['module.init', 'suite.init', 'suite.before', 'test.start', 'test.before', 'step.before', 'step.after', 'test.success', 'test.fail', 'test.error', 'test.skipped', 'test.after', 'test.end', 'suite.after'] as $event) {
            $handler = strtr($event, '.', '_');
            $events .= "'$event' => '$handler', ";
            $handlers .= "public function $handler(\$e) { " . sprintf(self::LOG, "$event" . ($event === 'suite.after' ? ' ({$e->getSuite()->getTestCount()})' : '')) . ' } ';
        }
        $I->writeProjectFile('tests/classes.php', "<?php
            class First extends Codeception\\Module { $hooks public function doSomething() {} }
            class Second extends First { public static bool \$includeInheritedActions = false; }
            class Watcher extends Codeception\\Extension { public static array \$events = [$events]; $handlers }
            class Vips extends Codeception\\GroupObject { public static \$group = 'vip';
                public function _before(Codeception\\Event\\TestEvent \$e) { " . sprintf(self::LOG, 'vip: before') . " }
                public function _after(Codeception\\Event\\TestEvent \$e) { " . sprintf(self::LOG, 'vip: after') . ' } }');
    }

    private function writeCest(CliTester $I, string $name, string $body): void
    {
        $I->writeProjectFile("tests/Unit/{$name}Cest.php", "<?php\nuse Codeception\\Attribute\\{After, Before, DataProvider, Depends, Examples, Group, Prepare};\nuse Support\\UnitTester;\nclass {$name}Cest { $body }");
    }

    /** @return string[] */
    private function grabLog(CliTester $I): array
    {
        return explode("\n", trim($I->grabProjectFile('out/log')));
    }

    public function callsHooksAndListenersInOrder(CliTester $I): void
    {
        $method = static fn(string $name, string $code = '') => "public function $name(UnitTester \$I) { " . sprintf(self::LOG, "test: $name") . " $code } ";
        $this->writeCest($I, 'Full', $method('_before') . $method('_passed') . $method('_after') . $method('_failed')
            . 'protected function first() { ' . sprintf(self::LOG, 'test: first') . ' } protected function last() { ' . sprintf(self::LOG, 'test: last') . ' } '
            . '#[Group("vip"), Before("first"), After("last")] ' . $method('works', '$I->doSomething();'));
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->assertSame([
            'module.init',
            'First: _initialize', 'Second: _initialize', 'bootstrap of the suite', 'suite.init',
            'First: _beforeSuite', 'Second: _beforeSuite', 'suite.before',
            'test.start',
            'vip: before', 'First: _before', 'Second: _before', 'test.before',
            'test: _before', 'test: first', 'test: works',
            'First: _beforeStep', 'Second: _beforeStep', 'step.before', 'Second: _afterStep', 'First: _afterStep', 'step.after',
            'test: last', 'test: _passed', 'test: _after',
            'test.success',
            'vip: after', 'Second: _after', 'First: _after', 'test.after',
            'test.end',
            'Second: _afterSuite', 'First: _afterSuite', 'suite.after (1)',
        ], $this->grabLog($I));
    }

    #[Examples('throw new TypeError("bad");', 'test.error', 'TypeError: bad')]
    #[Examples('throw new RuntimeException("bad");', 'test.error', 'bad')]
    #[Examples('PHPUnit\Framework\Assert::fail("bad");', 'test.fail', 'bad')]
    public function tellsModulesAboutFailuresBeforeTheyCleanUp(CliTester $I, Example $example): void
    {
        [$code, $event, $message] = $example;
        $this->writeCest($I, 'Bad', 'public function _failed() { ' . sprintf(self::LOG, 'test: _failed') . ' } public function _after() { ' . sprintf(self::LOG, 'test: _after') . " } public function test() { $code }");
        $I->runCodecept('run');
        $I->seeFailure();
        $log = $this->grabLog($I);
        $I->assertSame(
            ['test: _failed', 'test: _after', "Second: _failed $message", "First: _failed $message", $event, 'Second: _after', 'First: _after', 'test.after', 'test.end'],
            array_slice($log, array_search('test.before', $log, true) + 1, 9),
        );
    }

    #[Examples('', '', '', '', ['inject', '_before', 'before', 'setUp', 'test', 'tearDown', 'after', '_after'])]
    #[Examples('(100)', '(-100)', '', '', ['inject', '_before', 'before', 'setUp', 'test', 'tearDown', 'after', '_after'])]
    #[Examples('', '', 'parent::setUp();', 'parent::tearDown();', ['inject', '_before', 'before', 'setUp', 'test', 'tearDown', 'after', '_after'])]
    public function setsUpUnitTestsThatOverrideMethodsOfPhpunit(CliTester $I, Example $example): void
    {
        [$before, $after, $setUp, $tearDown, $expected] = $example;
        $log = static fn(string $name) => sprintf(self::LOG, "test: $name");
        $I->writeProjectFile('tests/Unit/OverrideTest.php', "<?php
            use PHPUnit\\Framework\\Attributes\\{After, Before};
            class OverrideTest extends Codeception\\Test\\Unit {
                protected Support\\UnitTester \$tester;
                private Codeception\\Scenario \$injected;
                protected function _inject(Codeception\\Scenario \$scenario) { \$this->injected = \$scenario; {$log('inject')} }
                protected function _before() { {$log('_before')} }
                #[Before$before] protected function first() { {$log('before')} }
                protected function setUp(): void { $setUp \$this->tester->doSomething(); \$this->assertNotNull(\$this->injected); {$log('setUp')} }
                public function testIt() { {$log('test')} }
                protected function tearDown(): void { $tearDown {$log('tearDown')} }
                #[After$after] protected function last() { {$log('after')} }
                protected function _after() { {$log('_after')} }
            }");
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->assertSame($expected, array_values(preg_replace('~^test: ~', '', preg_grep('~^test: ~', $this->grabLog($I)))));
    }

    public function doesNotSetUpWhatIsSkipped(CliTester $I): void
    {
        $this->writeCest($I, 'Later', 'public function _failed() { throw new Exception("not a failure"); } #[Codeception\Attribute\Skip("Later"), Group("vip")] public function attribute() {} public function code(UnitTester $I, Codeception\Scenario $scenario) { $scenario->skip("Now"); }');
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->seeInOutput('Skipped: 2');
        $log = $this->grabLog($I);
        $I->assertSame(['test.start', 'test.skipped', 'test.end'], array_slice($log, array_search('test.start', $log, true), 3));
        $I->assertSame([], preg_grep('~_failed~', $log));
    }

    public function injectsNewObjectsIntoEachTest(CliTester $I): void
    {
        $I->writeProjectFile('tests/_support/Page.php', '<?php namespace Support; class Page { public int $visits = 0; public function __construct(public UnitTester $I) {} }');
        $test = 'public function %s(UnitTester $I, Support\Page $page) { PHPUnit\Framework\Assert::assertSame($I, $page->I); PHPUnit\Framework\Assert::assertSame(1, ++$page->visits); } ';
        $this->writeCest($I, 'Page', 'private $page; public function _inject(Support\Page $page) { $this->page = $page; } public function _before(UnitTester $I) { PHPUnit\Framework\Assert::assertSame($I, $this->page->I); } ' . sprintf($test, 'one') . sprintf($test, 'two'));
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->seeInOutput('OK (2 tests, 6 assertions)');
    }

    public function keepsTheObjectOfAClassOfTests(CliTester $I): void
    {
        $this->writeCest($I, 'State', <<<'PHP'
            private $id; private $prepared;
            protected function configure() { $this->prepared = true; }
            #[Prepare('configure')] public function creates() { PHPUnit\Framework\Assert::assertTrue($this->prepared); $this->id = 42; }
            #[Depends('creates')] public function reads() { PHPUnit\Framework\Assert::assertSame(42, $this->id); }
            PHP);
        $I->runCodecept('run');
        $I->seeInOutput('OK (2 tests, 2 assertions)');
    }

    public function ignoresHooksDeclaredForAClass(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/LoopCest.php', '<?php #[Codeception\Attribute\Before("login")] class LoopCest { protected function login() { echo "[login]"; } public function test() {} }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test, 0 assertions)');
        $I->dontSeeInOutput('[login]');
    }

    public function dependsOnTestsOfAnyFormatAndSuite(CliTester $I): void
    {
        $I->writeProjectFile('codeception.yml', "paths: {output: out}\nsuites: {Early: {path: Early}, Late: {path: Late, actor: LateTester}}");
        $I->writeProjectFile('tests/Early/SetupTest.php', '<?php class SetupTest extends PHPUnit\Framework\TestCase { function testUp() { $this->assertTrue(true); } function testDown() { $this->fail("down"); } }');
        $I->writeProjectFile('tests/Late/LoginCept.php', '<?php $I = new LateTester($scenario);');
        $I->writeProjectFile('tests/Late/ACest.php', '<?php class ACest {
            /** @depends LoginCept */ public function cept() {}
            /** @depends SetupTest:testUp */ public function other() {}
            /** @depends SetupTest:testDown */ public function failed() {}
            /** @depends nobody */ public function missing() {}
        }');
        $I->runCodecept('run', '-v');
        $I->seeInOutput('✔ ACest: Cept');
        $I->seeInOutput('✔ ACest: Other');
        $I->seeInOutput('This test depends on SetupTest:testDown to pass');
        $I->seeInOutput('This test depends on nobody to pass');
        $I->seeInOutput('Tests: 7, Assertions: 1, Failures: 1, Skipped: 2.');
    }

    public function givesDataProvidersTheActor(CliTester $I): void
    {
        $this->writeCest($I, 'Data', <<<'PHP'
            private $names; public function __construct() { $this->names = ['a', 'b']; }
            protected function typed(UnitTester $I) { return [[$I::class]]; }
            private function untyped($I) { yield 'name' => [$I::class, $this->names[1]]; }
            #[DataProvider('typed'), DataProvider('untyped')]
            public function test($I, $scenario, $example) { PHPUnit\Framework\Assert::assertSame(UnitTester::class, $example[0]); }
            PHP);
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->seeInOutput('OK (2 tests, 2 assertions)');
        $this->writeCest($I, 'Data', 'protected function wrong() { return 5; } #[DataProvider("wrong")] public function test() {}');
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput("DataProvider 'wrong' for DataCest::test must return iterable data, got int\n");
    }

    public function explainsThatAnActorIsMissing(CliTester $I): void
    {
        $I->writeProjectFile('codeception.yml', 'suites: {Unit: {path: Unit}}');
        $this->writeCest($I, 'Any', 'public function needsNone() {} public function needsOne(Codeception\Actor $I) {}');
        $I->runCodecept('run');
        $I->seeInOutput('✔ AnyCest: Needs none');
        $I->seeInOutput('needsOne() of AnyCest:needsOne needs an actor');
    }

    public function reportsAModuleThatFailsToCleanUp(CliTester $I): void
    {
        $I->writeProjectFile('codeception.yml', "paths: {output: out}\nbootstrap: classes.php\nsuites: {Unit: {path: Unit, modules: {enabled: [\\Broken]}}}");
        $I->writeProjectFile('tests/classes.php', '<?php class Broken extends Codeception\Module { public function _after(Codeception\TestInterface $t) { throw new Exception("can\'t clean up"); } }');
        $this->writeCest($I, 'Two', 'public function one() {} public function two() {}');
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput("can't clean up");
        $I->seeInOutput('Tests: 2, Assertions: 0, Errors: 2.');
    }

    public function reportsWhyASuiteCannotBeSetUp(CliTester $I): void
    {
        $I->writeProjectFile('codeception.yml', "paths: {output: out}\nbootstrap: classes.php\nsuites: {Unit: {path: Unit, modules: {enabled: [\\Broken]}}}");
        $I->writeProjectFile('tests/classes.php', '<?php class Broken extends Codeception\Module { public function _beforeSuite(array $s = []) { throw new Exception("no connection"); } public function _afterSuite() { throw new Exception("nothing to close"); } }');
        $this->writeCest($I, 'Any', 'public function test() {}');
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('no connection');
        $I->dontSeeInOutput('nothing to close');
    }

    public function loadsBootstrapFiles(CliTester $I): void
    {
        $I->writeProjectFile('codeception.yml', "paths: {output: out}\nbootstrap: first.php\nsettings: {bootstrap: shared.php}\nsuites: {Unit: {}, Other: {}}");
        $I->writeProjectFile('tests/first.php', '<?php echo "[project]";');
        $I->writeProjectFile('tests/shared.php', '<?php echo "[suites]";');
        $I->writeProjectFile('tests/Unit/shared.php', '<?php echo "[unit]";');
        $this->writeCest($I, 'Any', 'public function test() {}');
        $I->writeProjectFile('tests/Other/OtherCest.php', '<?php class OtherCest { function test() {} }');
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->assertSame(1, preg_match('~\[project\].*\[unit\].*\[suites\]~s', $I->grabOutput()), $I->grabOutput());
        $I->assertSame(1, substr_count($I->grabOutput(), '[suites]'));
    }

    public function preparesModulesForUnitTests(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Shop]}}}");
        $I->writeProjectFile('classes.php', '<?php class Shop extends Codeception\Module { protected array $config = ["open" => "no"]; function _before(Codeception\TestInterface $t) { echo "[open: {$this->config["open"]}]"; } }');
        $I->writeProjectFile('tests/Unit/ATest.php', '<?php class ATest extends Codeception\Test\Unit { protected function open(Shop $shop, UnitTester $I, Codeception\Scenario $scenario) { $shop->_reconfigure(["open" => "yes"]); } #[Codeception\Attribute\Prepare("open")] function testA() ' . Codecept::PASS . ' function testB() ' . Codecept::PASS . ' }');
        $I->runCodecept('run');
        $I->assertMatchesRegularExpression('~\[open: yes\].*\[open: no\]~s', $I->grabOutput());
    }

    public function showsWhatModulesAddToAFailure(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [Asserts, \\Shop]}}}");
        $I->writeProjectFile('classes.php', '<?php class Shop extends Codeception\Module { function _failed(Codeception\TestInterface $t, Exception $e) { $t->getScenario()->comment("closed"); } }');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a(UnitTester $I) { $I->assertTrue(false); } }');
        $I->runCodecept('run');
        $I->seeInOutput("Scenario Steps:\n\n 2. // closed\n 1. \$I->assertTrue(false)");
    }
}

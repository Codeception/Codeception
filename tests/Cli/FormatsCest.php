<?php

declare(strict_types=1);

namespace Tests\Cli;

use PHPUnit\Framework\SkippedWithMessageException;
use Tests\Support\CliTester;

final class FormatsCest
{
    public function runsScripts(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/ShopCept.php', <<<'PHP'
            <?php
            // @group shop
            $I = new Support\UnitTester($scenario);
            $I->wantTo('buy books');
            $I->am('customer');
            $I->am('admin');
            $I->lookForwardTo('read');
            $I->expect('a shop');
            $I->execute(function () { echo '[executed]'; });
            $I->assertSame('shop', $scenario->getGroups()[0]);
            PHP);
        $I->runCodecept('run', 'Unit', 'ShopCept', '--steps', '--xml', '--phpunit-xml');
        $I->seeSuccess();
        foreach (['ShopCept: Buy books', 'As a customer', 'As an admin', 'So that I read', 'I expect a shop', '[executed]'] as $text) {
            $I->seeInOutput($text);
        }
        $case = simplexml_load_string($I->grabProjectFile('tests/_output/report.xml'))->testsuite->testcase;
        $I->assertSame(['Shop', 'buy books', ''], [(string) $case['name'], (string) $case['feature'], (string) $case['class']]);
        $I->assertSame('Shop', (string) simplexml_load_string($I->grabProjectFile('tests/_output/phpunit-report.xml'))->testsuite->testsuite['name']);
        $I->runCodecept('run', 'Unit', '-g', 'shop');
        $I->seeInOutput('OK (1 test,');
    }

    public function runsTestCasesWithModules(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/UserTest.php', <<<'PHP'
            <?php
            class UserTest extends Codeception\Test\Unit
            {
                protected Support\UnitTester $tester;
                protected function _before() { echo '[before]'; }
                protected function _after() { echo '[after]'; }
                public function testTester(): void
                {
                    $this->tester->assertTrue(true);
                    $this->assertInstanceOf(Codeception\Module\Asserts::class, $this->getModule('Asserts'));
                    $this->assertSame(['Unit', ''], [$this->getCurrent('suite'), $this->getCurrent('env')]);
                    $this->assertSame(5, $this->make(Calculator::class, ['add' => 5])->add(1, 2));
                }
                public function testBroken(): void { $this->getModule('Db'); }
            }
            PHP);
        $I->runCodecept('run', 'Unit', 'UserTest', '--xml');
        $I->seeInOutput('✔ UserTest: Tester');
        $I->seeInOutput('UserTest: Broken');
        $I->seeInOutput("Module Db couldn't be connected");
        $case = simplexml_load_string($I->grabProjectFile('tests/_output/report.xml'))->testsuite->testcase;
        $I->assertSame(['testTester', 'UserTest', '[before][after]'], [(string) $case['name'], (string) $case['class'], (string) $case->{'system-out'}]);
    }

    public function supportsFeaturesOfPhpunit(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/OtherTest.php', '<?php class OtherTest extends PHPUnit\Framework\TestCase { function testMade() { $this->assertTrue(true); return 7; } }');
        $I->writeProjectFile('tests/Unit/PlainTest.php', <<<'PHP'
            <?php
            use PHPUnit\Framework\Attributes\{Before, DataProvider, DataProviderExternal, Depends, DependsExternal, DependsUsingDeepClone, Group, Large, TestDox, TestWith};

            class Rows { static function all() { return ['external' => [3]]; } }

            #[Large]
            class PlainTest extends PHPUnit\Framework\TestCase
            {
                static $shared;
                static function setUpBeforeClass(): void { self::$shared = 'ready'; }
                static function tearDownAfterClass(): void { echo '[class is done]'; }
                private $isPrepared = false;
                #[Before] function prepare(): void { $this->isPrepared = true; }
                static function rows() { yield 'one' => [1]; yield [2]; }
                #[DataProvider('rows'), DataProviderExternal(Rows::class, 'all')] function testData($n) { $this->assertGreaterThan(0, $n); }
                #[TestWith([1, 2])] #[TestWith([2, 3])] function testWith($a, $b) { $this->assertSame($a + 1, $b); }
                function testProducer() { $this->assertSame(['ready', true], [self::$shared, $this->isPrepared]); return new ArrayObject(['a']); }
                #[Depends('testProducer'), DependsExternal(OtherTest::class, 'testMade')] function testConsumer(ArrayObject $list, int $made) { $list[] = 'b'; $this->assertSame([2, 7], [count($list), $made]); }
                #[DependsUsingDeepClone('testProducer')] function testClone(ArrayObject $list) { $list[] = 'c'; $this->assertContains('a', $list); }
                #[Depends('testProducer'), Depends('testClone')] function testOriginal(ArrayObject $list) { $this->assertNotContains('c', $list); }
                /** @depends testFails */ function testNever($x) { $this->fail('It should be skipped'); }
                function testFails() { $this->assertTrue(false); }
                function testMock() { $m = $this->createMock(Countable::class); $m->expects($this->once())->method('count')->willReturn(5); $this->assertSame(5, $m->count()); }
                function testMissingCall() { $this->createMock(Countable::class)->expects($this->once())->method('count'); }
                function testPrints() { $this->expectOutputString('text'); echo 'text'; }
                function testException() { $this->expectException(LogicException::class); $this->expectExceptionMessage('no'); throw new LogicException('no'); }
            }
            PHP);
        $I->runCodecept('run', 'Unit', '--filter', 'PlainTest|OtherTest');
        $I->seeInOutput('Tests: 16,');
        $I->seeInOutput('Failures: 2, Skipped: 1.');
        foreach (['Data | "one"', 'Data | "external"', 'With | #1', 'Consumer', 'Clone', 'Mock', 'Prints', 'Exception'] as $name) {
            $I->seeInOutput("✔ PlainTest: $name");
        }
        $I->seeInOutput('was expected to be');
        $I->assertSame(1, substr_count($I->grabOutput(), '[class is done]'));
        $I->runCodecept('run', 'Unit', '-g', 'large');
        $I->seeInOutput('PlainTest: Producer');
        $I->dontSeeInOutput('CalculatorTest');
    }

    public function reportsClassesThatCannotBeSetUp(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/DownTest.php', '<?php class DownTest extends PHPUnit\Framework\TestCase { static function setUpBeforeClass(): void { throw new Exception("server is down"); } function testA() { $this->assertTrue(true); } }');
        $I->runCodecept('run', 'Unit', 'DownTest');
        $I->seeFailure();
        $I->seeInOutput('server is down');
        $I->dontSeeInOutput('✔');
    }

    public function restoresGlobalVariables(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/GlobalsTest.php', '<?php class GlobalsTest extends PHPUnit\Framework\TestCase { function testA() { $GLOBALS["dirt"] = 1; $this->assertTrue(true); } function testB() { $this->assertArrayNotHasKey("dirt", $GLOBALS); } }');
        $I->runCodecept('run', 'Unit', 'GlobalsTest', '-o', 'settings: backup_globals: true');
        $I->seeSuccess();
        $I->runCodecept('run', 'Unit', 'GlobalsTest');
        $I->seeFailure();
    }

    public function callsFriends(CliTester $I): void
    {
        $I->writeProjectFile('tests/Support/Helper/Chat.php', <<<'PHP'
            <?php namespace Support\Helper;
            class Chat extends \Codeception\Module implements \Codeception\Lib\Interfaces\MultiSession {
                private string $user = 'me';
                public function seeUser(string $name): void { $this->assertSame($name, $this->user); }
                public function amUser(string $name): void { $this->user = $name; }
                public function _initializeSession(): void { $this->user = 'nobody'; }
                public function _loadSession($session): void { $this->user = $session; }
                public function _backupSession(): string { return $this->user; }
                public function _closeSession($session = null): void {}
                public function _getName(): string { return 'Chat'; }
            }
            PHP);
        $I->writeProjectFile('tests/Unit.suite.yml', 'actor: UnitTester
modules: {enabled: [\Support\Helper\Chat]}');
        $I->writeProjectFile('tests/Support/UnitTester.php', '<?php namespace Support; class UnitTester extends \Codeception\Actor { use _generated\UnitTesterActions; use \Codeception\Lib\Actor\Shared\Friend; }');
        $I->writeProjectFile('tests/Unit/ChatCest.php', '<?php class ChatCest { function chats(Support\UnitTester $I) {
            $nick = $I->haveFriend("nick");
            $nick->does(function (Support\UnitTester $I) { $I->seeUser("nobody"); $I->amUser("nick"); });
            $I->seeUser("me");
            $I->haveFriend("nick")->does(fn($I) => $I->seeUser("nick"));
            $nick->leave();
        } }');
        $I->runCodecept('run', 'Unit', 'ChatCest', '--steps');
        $I->seeSuccess();
        $I->seeInOutput('nick does');
        $I->seeInOutput('OK (1 test, 3 assertions)');
    }

    public function acceptsFormatsOfOtherPackages(CliTester $I): void
    {
        $I->writeProjectFile('tests/Support/Notes.php', <<<'PHP'
            <?php namespace Support;
            class Notes implements \Codeception\Test\Loader\LoaderInterface {
                private array $tests = [];
                public function getPattern(): string { return '~\.note$~'; }
                public function loadTests(string $filename): void { $this->tests[] = new Note($filename); }
                public function getTests(): array { return $this->tests; }
            }
            class Note extends \Codeception\Test\Test {
                public function __construct(string $file) { $this->getMetadata()->setName('note'); $this->getMetadata()->setFilename($file); }
                public function test(): void { \PHPUnit\Framework\Assert::assertSame("true\n", file_get_contents($this->getFileName())); }
                public function toString(): string { return 'Note ' . basename($this->getFileName()); }
                public function getSignature(): string { return $this->toString(); }
            }
            PHP);
        $I->writeProjectFile('tests/Unit.suite.yml', "actor: UnitTester\nformats: [\\Support\\Notes]");
        $I->writeProjectFile('tests/Unit/a.note', "true\n");
        $I->writeProjectFile('tests/Unit/b.note', "false\n");
        $I->runCodecept('run', 'Unit', '--filter', 'Note', '--xml', '--ext', 'RunFailed');
        $I->seeInOutput('✔ Note a.note');
        $I->seeInOutput('✖ Note b.note');
        $I->runCodecept('run', 'Unit', '-g', 'failed', '--ext', 'RunFailed');
        $I->seeInOutput('Tests: 1, Assertions: 1, Failures: 1.');
        $I->runCodecept('run', 'Unit', 'a.note');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }

    public function keepsHelpersNextToTests(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/MixedCest.php', '<?php class Helper {} class ClosedCest { private function __construct() {} function never() {} } abstract class BaseCest { function inherited() {} } class MixedCest extends BaseCest { static function make() {} private function hidden() {} function _after($I) {} function own() {} }');
        $I->runCodecept('run', 'Unit', 'MixedCest');
        $I->seeInOutput('OK (2 tests,');
    }

    public function reportsEveryFailureOfATestInOrder(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/TwiceCest.php', '<?php class TwiceCest { function _after() { throw new Exception("clean up"); } function fails() { throw new Exception("test"); } }');
        $I->runCodecept('run', 'Unit', 'TwiceCest');
        $I->assertMatchesRegularExpression('~1\) .*\[Exception\] test.*2\) .*\[Exception\] clean up~s', $I->grabOutput());
    }

    public function readsProvidersThatAreClosures(CliTester $I): void
    {
        (PHP_VERSION_ID >= 80500 && class_exists(\PHPUnit\Framework\Attributes\DataProviderClosure::class)) || throw new SkippedWithMessageException('Needs PHP 8.5 and PHPUnit 13');
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', '#[PHPUnit\Framework\Attributes\DataProviderClosure(static function () { return [[1], "two" => [2]]; })] function testA($x) { $this->assertGreaterThan(0, $x); }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (2 tests, 2 assertions)');
    }
}

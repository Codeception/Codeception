<?php

declare(strict_types=1);

namespace Tests\Cli;

use Tests\Support\CliTester;

final class WithoutPhpUnitCest
{
    public function _before(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, gherkin: {contexts: {default: [Steps]}}, modules: {enabled: [\\Shop]}, step_decorators: [Codeception\\Step\\ConditionalAssertion, Codeception\\Step\\TryTo, Codeception\\Step\\Retry]}}");
        $I->haveNoPhpUnit();
        $I->writeProjectFile('classes.php', <<<'PHP'
            <?php
            use Codeception\Exception\Failure;
            class Shop extends Codeception\Module {
                private $orders = 0;
                function grabShop(): ?Shop { return $this; }
                function order() { $this->orders++; }
                function seeOrders(int $number) { $this->orders === $number || throw new Failure("There are $this->orders orders instead of $number"); }
                function _before(Codeception\TestInterface $test) { $this->orders = 0; }
            }
            class Steps {
                function __construct(private UnitTester $I) {}
                #[Codeception\Attribute\When('I order :num times')] function order(int $times) { for ($i = 0; $i < $times; $i++) { $this->I->order(); } }
                #[Codeception\Attribute\Then('there are :num orders')] function see(int $number) { $this->I->seeOrders($number); }
            }
            PHP);
    }

    public function runsTestsOfItsOwnFormats(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/ShopCest.php', <<<'PHP'
            <?php
            use Codeception\Attribute as C;
            class ShopCest {
                #[C\Group('fast')] function orders(UnitTester $I) { $I->order(); $I->seeOrders(1); }
                #[C\Depends('orders')] function follows(UnitTester $I) { $I->seeOrders(0); }
                #[C\Depends('fails')] function isLeftOut() {}
                #[C\Examples(1), C\Examples(2)] function counts(UnitTester $I, Codeception\Example $example) { for ($i = 0; $i < $example[0]; $i++) { $I->order(); } $I->seeOrders($example[0]); }
                function fails(UnitTester $I) { $I->seeOrders(5); }
                function breaks() { throw new LogicException('broken'); }
                function failsTwice(UnitTester $I) { $I->canSeeOrders(1); $I->canSeeOrders(2); }
                function tries(UnitTester $I) { $I->tryToSeeOrders(1); $I->order(); $I->retrySeeOrders(1); }
                #[C\Skip('later')] function skips() {}
                #[C\Incomplete('todo')] function waits() {}
                function decides(Codeception\Scenario $scenario) { $scenario->skip('not today'); }
            }
            PHP);
        $I->writeProjectFile('tests/Unit/OldCept.php', '<?php $I = new UnitTester($scenario); $I->order(); $I->seeOrders(1);');
        $I->writeProjectFile('tests/Unit/shop.feature', "Feature: Shop\n Scenario: Orders\n  When I order 2 times\n  Then there are 2 orders\n Scenario: Unknown\n  When I pay\n");
        $I->runCodecept('run', '-v', '--xml', '--html');
        $I->seeFailure();
        foreach (['without PHPUnit', '✔ ShopCest: Orders', '✔ ShopCest: Follows', '✖ ShopCest: Fails twice', '✔ ShopCest: Tries', '✔ Shop: Orders', 'I Shop: Unknown', 'There are 0 orders instead of 5', 'later', 'todo', 'not today', '[LogicException] broken', 'Tests: 15,', 'Errors: 1, Failures: 3, Skipped: 3, Incomplete: 2.'] as $text) {
            $I->seeInOutput($text);
        }
        $I->assertSame(15, substr_count($I->grabProjectFile('out/report.xml'), '<testcase '));
        $I->assertStringContainsString('There are 0 orders instead of 5', $I->grabProjectFile('out/report.html'));
        $I->runCodecept('run', '-g', 'fast');
        $I->seeInOutput('OK (1 test,');
    }

    public function tellsWhatNeedsPhpunit(CliTester $I): void
    {
        $I->writeTest('ATest', 'function testA() {}');
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('Class "PHPUnit\Framework\TestCase" not found');
        $I->seeInOutput('Install phpunit/phpunit, which this code needs');
        $I->writeProjectFile('tests/Unit/ATest.php', '<?php');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a() { PHPUnit\Framework\Assert::assertTrue(true); } }');
        $I->runCodecept('run');
        $I->seeInOutput('Class "PHPUnit\Framework\Assert" not found');
        $I->seeInOutput('Install phpunit/phpunit, which this code needs');
        $I->seeInOutput('Errors: 1.');
    }

    public function suggestsStepsThatWork(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/shop.feature', "Feature: Shop\n Scenario: Unknown\n  When I pay\n");
        $I->runCodecept('gherkin:snippets', 'Unit');
        $I->seeInOutput('throw new \Codeception\Exception\Incomplete(');
        $I->runCodecept('dry-run', 'Unit');
        $I->seeSuccess();
    }

    public function givesNoObjectsInDryRuns(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a(UnitTester $I) { $I->comment(get_debug_type($I->grabShop())); $I->order(); } }');
        $I->runCodecept('dry-run', 'Unit');
        $I->seeInOutput(" null\n I order");
        $I->dontSeeInOutput('not found');
    }

    public function countsNoAssertions(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a(UnitTester $I) { $I->seeOrders(0); } }');
        $I->runCodecept('run', '-o', 'settings: report_useless_tests: true');
        $I->seeSuccess();
        $I->seeInOutput("'report_useless_tests' has no effect");
    }

    public function coversCode(CliTester $I): void
    {
        extension_loaded('pcov') || extension_loaded('xdebug') || throw new \PHPUnit\Framework\SkippedWithMessageException('Needs a coverage driver');
        $I->writeProjectFile('src/Price.php', "<?php\nclass Price\n{\n    function get()\n    {\n        return 5;\n    }\n}\n");
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php require_once __DIR__ . "/../../src/Price.php"; class ACest { function a() { (new Price())->get(); } }');
        $I->runCodecept('run', '--coverage-xml', '-o', 'coverage: enabled: true', '-o', 'coverage: include: [src/*]');
        $I->seeSuccess();
        $I->assertStringContainsString('coveredstatements="1"', $I->grabProjectFile('out/coverage.xml'));
    }
}

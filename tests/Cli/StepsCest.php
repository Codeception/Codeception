<?php

declare(strict_types=1);

namespace Tests\Cli;

use Tests\Support\CliTester;

final class StepsCest
{
    public function triesAndRetriesActions(CliTester $I): void
    {
        $I->runCodecept('run', 'Steps', 'DecoratorsCest:triesAndRetries');
        $I->seeSuccess();
        $I->seeInOutput('OK (1 test');
    }

    public function recordsConditionalFailures(CliTester $I): void
    {
        $I->runCodecept('run', 'Steps', 'DecoratorsCest:carriesOnAfterFailures');
        $I->seeFailure();
        $I->seeInOutput("+'First'");
        $I->seeInOutput("+'Second'");
        $I->seeInOutput('Tests: 1, Assertions: 3, Failures: 2.');
    }

    public function buildsActorsWithoutRunningTests(CliTester $I): void
    {
        $I->runCodecept('build');
        $I->seeSuccess();
        $I->assertStringContainsString('function canSeeTitle(string $title)', $I->grabProjectFile('tests/Support/_generated/StepsTesterActions.php'));
    }

    public function printsEachStep(CliTester $I): void
    {
        foreach (['--steps', '--debug'] as $option) {
            $I->runCodecept('run', 'Unit', 'BrokenCest:/:(fails|passes)$/', $option);
            $I->seeInOutput("BrokenCest: Fails\nSignature: BrokenCest:fails\nTest: tests/Unit/BrokenCest.php:fails\nScenario --\n I assert same 4,3\n FAIL\n");
            $I->seeInOutput(" I assert true true\n PASSED\n");
        }
        $I->runCodecept('run', 'Unit', 'BrokenCest:dependsOnFailure', '--steps');
        $I->seeInOutput("Scenario --\n SKIPPED\nThis test depends on BrokenCest:fails to pass\n");
    }

    public function tellsHowOftenItRetries(CliTester $I): void
    {
        $I->runCodecept('run', 'Steps', 'DecoratorsCest:triesAndRetries', '--debug');
        foreach (['Failed to perform: Failed asserting that two strings', 'Retrying #1 in 1ms', 'Retrying #2 in 2ms'] as $text) {
            $I->seeInOutput($text);
        }
    }

    public function namesStepsOfTestCases(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/BadTest.php', '<?php class BadTest extends Codeception\Test\Unit { function testA() { $this->tester->assertSame(1, 2); } function testB() { $this->expectException(PHPUnit\Framework\AssertionFailedError::class); $this->tester->assertSame(1, 2); } }');
        $I->runCodecept('run', 'Unit', 'BadTest');
        $I->seeInOutput(' Step  Assert same 1,2');
        $I->seeInOutput('Tests: 2, Assertions: 3, Failures: 1.');
    }

    public function groupsStepsByTheirCalls(CliTester $I): void
    {
        $I->writeProjectFile('tests/Support/UnitTester.php', '<?php namespace Support; class UnitTester extends \Codeception\Actor { use _generated\UnitTesterActions; function signIn() { $this->comment("note"); $this->assertTrue(true); } }');
        $I->writeProjectFile('tests/Unit/PageCest.php', "<?php class PageCest { function signs(Support\UnitTester \$I) {\n\$I->signIn();\n\$I->signIn();\n} }");
        $I->runCodecept('run', 'Unit', 'PageCest', '--steps');
        $I->seeInOutput(str_repeat(" I sign in\n   note\n   I assert true true\n", 2));
    }

    public function callsActionsByTheirAliases(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Shop]}}}");
        $I->writeProjectFile('classes.php', '<?php class Shop extends Codeception\Module { static array $aliases = ["buy" => "order"]; function order($x) { echo "[ordered $x]"; } }');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a($I) { $I->buy("tea"); } }');
        $I->runCodecept('run');
        $I->seeInOutput('[ordered tea]');
    }

    public function decoratesActionsOfAnyKind(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Shop]}}}");
        $I->writeProjectFile('classes.php', '<?php class Shop extends Codeception\Module { function seeCount(int $n): int { $this->assertSame(1, $n); return $n; } function seeIt() {} function canSeeIt() { echo "[own]"; } }');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a(UnitTester $I) { $I->canSeeCount(2); $I->canSeeIt(); } }');
        $I->runCodecept('run');
        $I->seeInOutput('[own]');
        $I->seeInOutput('Tests: 1, Assertions: 1, Failures: 1.');
    }

    public function printsStepsOnceInAnyDirectory(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('my_generated/codeception.yml', 'suites: {Unit: {actor: UnitTester, modules: {enabled: [Asserts]}}}');
        $I->writeProjectFile('my_generated/tests/Unit/ACest.php', '<?php class ACest { function a(UnitTester $I) { $I->assertTrue(false); } }');
        $I->runCodecept('run', '-c', 'my_generated', '--steps');
        $I->seeInOutput("Scenario --\n I assert true false\n FAIL");
        $I->seeInOutput('$I->assertTrue(false) at tests/Unit/ACest.php:1');
    }

    public function rebuildsActorsWhenDecoratorsChange(CliTester $I): void
    {
        $settings = $I->grabProjectFile('tests/Steps.suite.yml');
        $I->writeProjectFile('tests/Steps.suite.yml', str_replace('    - Codeception\Step\TryTo', '', $settings));
        $I->runCodecept('run', 'Steps');
        $I->assertStringNotContainsString('function tryTo', $I->grabProjectFile('tests/Support/_generated/StepsTesterActions.php'));
        $I->writeProjectFile('tests/Steps.suite.yml', $settings);
        $I->runCodecept('run', 'Steps');
        $I->assertStringContainsString('function tryTo', $I->grabProjectFile('tests/Support/_generated/StepsTesterActions.php'));
    }

    public function waitsBeforeItRetries(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Shop]}, step_decorators: [Codeception\\Step\\Retry]}}");
        $I->writeProjectFile('classes.php', '<?php class Shop extends Codeception\Module { private $open = 0; function open() { $this->open = microtime(true) + 0.15; } function seeOpen() { $this->assertGreaterThan($this->open, microtime(true)); } }');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a(UnitTester $I) { $I->open(); $I->retrySeeOpen(); } }');
        $I->runCodecept('run', '--debug');
        $I->seeSuccess();
        $I->seeInOutput('Retrying #1 in 200ms');
    }

    public function describesDecoratedActions(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Shop]}, step_decorators: [Codeception\\Step\\Retry, Codeception\\Step\\TryTo, Codeception\\Step\\ConditionalAssertion]}, Own: {actor: OwnTester, modules: {enabled: [\\Shop]}, step_decorators: [Again]}}");
        $I->writeProjectFile('classes.php', <<<'PHP'
            <?php
            class Shop extends Codeception\Module {
                /**
                 * Finds a product
                 *
                 * ```php
                 * $I->seeProduct('tea');
                 * ```
                 *
                 * @param string $name of the
                 *   product
                 * @return array{
                 *   price: int
                 * }
                 * @phpstan-assert non-empty-string $name
                 * @deprecated use grabProduct()
                 */
                function seeProduct(string $name): array { $this->assertSame('tea', $name); return []; }
                function seeNothing(): void { $this->fail('something'); }
            }
            class Again implements Codeception\Step\GeneratedStep { static function getTemplate(Codeception\Util\Template $t): ?Codeception\Util\Template { return Codeception\Step\Retry::getTemplate($t)->place('action', 'again' . ucfirst($t->getVar('method'))); } }
            PHP);
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a(UnitTester $I) { $I->retry(1, 1); $I->retrySeeProduct("tea"); $I->canSeeNothing(); } }');
        $I->writeProjectFile('tests/Own/OwnCest.php', '<?php class OwnCest { function a(OwnTester $I) { $I->retry(1, 1); $I->againSeeProduct("tea"); } }');
        $I->runCodecept('run');
        $I->seeInOutput('Tests: 2, Assertions: 3, Failures: 1.');
        $code = $I->grabProjectFile('tests/_support/_generated/UnitTesterActions.php');
        $parameters = "     * @param string \$name of the\n     *   product\n";
        $I->assertStringContainsString("see \$I->retry()\n$parameters     * @return array{\n     *   price: int\n     * }\n     * @phpstan-assert non-empty-string \$name\n     * @deprecated use grabProduct()\n     * @see \\Shop::seeProduct()\n     */\n    public function retrySeeProduct(string \$name): array {\n", $code);
        $I->assertStringContainsString("Returns whether the action succeeded\n$parameters     * @deprecated use grabProduct()\n     * @see \\Shop::seeProduct()\n     */\n    public function tryToSeeProduct(string \$name): bool {\n", $code);
        $I->assertStringContainsString('function canSeeProduct(string $name) {', $code);
        $I->assertStringContainsString('function canSeeNothing(): void {', $code);
        $I->assertStringContainsString("func_get_args(), \$this->retryNum, \$this->retryInterval));\n", $code);
    }

    public function reportsDeprecatedActionsOnce(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Shop]}, step_decorators: [Codeception\\Step\\Retry]}}");
        $I->writeProjectFile('classes.php', '<?php class Shop extends Codeception\Module { #[Deprecated("use order")] function buy() { trigger_error("old shop", E_USER_DEPRECATED); } }');
        $I->writeProjectFile('tests/Unit/ACest.php', "<?php class ACest { function a(UnitTester \$I) {\n\$I->buy();\n\$I->retryBuy(); } }");
        $I->runCodecept('run');
        $I->assertSame(3, substr_count($I->grabOutput(), 'DEPRECATION:'));
        $I->seeInOutput('2x DEPRECATION: old shop');
        $I->assertMatchesRegularExpression('~UnitTester::buy\(\) is deprecated, use order \S+ACest\.php:2\n~', $I->grabOutput());
        $I->assertMatchesRegularExpression('~UnitTester::retryBuy\(\) is deprecated, use order \S+ACest\.php:3\n~', $I->grabOutput());
    }

    public function acceptsMethodsWrittenForVersion5(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: ShopTester, modules: {enabled: [Asserts]}}}");
        $I->writeProjectFile('classes.php', '<?php class Guest extends Codeception\Lib\Friend { public function does(callable $closure) { return parent::does($closure); } } new ReflectionClass("Guest");');
        $I->writeProjectFile('tests/_support/ShopTester.php', '<?php class ShopTester extends Codeception\Actor { use _generated\ShopTesterActions; public function __construct(protected readonly Codeception\Scenario $scenario) {} public function execute(\Closure $callable): self { return parent::execute($callable); } }');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a(ShopTester $I) { $I->execute(fn() => $I->assertTrue(true)); } }');
        $I->runCodecept('run', '--steps');
        $I->seeSuccess();
        $I->seeInOutput("I execute callable function\n I assert true true");
    }

    public function groupsStepsOfEndlessArrays(CliTester $I): void
    {
        $I->writeProjectFile('tests/Support/Page.php', '<?php namespace Support; class Page { function __construct(private UnitTester $I) {} function opens(array $data) { $this->I->assertTrue(true); $this->I->assertFalse(false); } }');
        $I->writeProjectFile('tests/Unit/PageCest.php', '<?php class PageCest { function a(Support\Page $page) { for ($i = 0; $i < 2; $i++) { $a = ["x" => 1]; $b = ["a" => &$a]; $a["b"] = &$b; $page->opens($a); unset($a, $b); } } }');
        $I->runCodecept('run', 'Unit', 'PageCest', '--steps');
        $I->seeSuccess();
        $I->seeInOutput('Support\Page: opens {"x":1,"b":{"a":');
        $I->seeInOutput('OK (1 test, 4 assertions)');
    }
}

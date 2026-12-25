<?php

declare(strict_types=1);

namespace Tests\Cli;

use Tests\Support\CliTester;

final class InspectCest
{
    public function printsStepsWithoutPerformingThem(CliTester $I): void
    {
        $I->runCodecept('dry-run', 'Steps');
        $I->seeSuccess();
        $I->seeInOutput('Signature: DecoratorsCest:carriesOnAfterFailures');
        $I->seeInOutput(' I can see title "First"');
        $I->runCodecept('dry-run', 'tests/Web/HomeCest.php');
        $I->seeSuccess();
        $I->seeInOutput(' I am on page "/"');
        $I->seeInOutput(' I see "42"');
    }

    public function printsStepsOfEachExample(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/DataCest.php', '<?php class DataCest { #[Codeception\Attribute\Examples("a"), Codeception\Attribute\Examples("b")] function shows(Support\UnitTester $I, Codeception\Example $example) { $I->assertNotEmpty($example[0]); } }');
        $I->runCodecept('dry-run', 'Unit', 'DataCest');
        $I->seeInOutput(' I assert not empty "a"');
        $I->seeInOutput(' I assert not empty "b"');
    }

    public function printsFeaturesWithUndefinedSteps(CliTester $I): void
    {
        $I->runCodecept('dry-run', 'Features', 'checkout.feature');
        $I->seeSuccess();
        $I->seeInOutput(' When i pay with a cheque');
        $I->seeInOutput('INCOMPLETE');
        $I->seeInOutput('Step definition for `I pay with a cheque` not found in contexts');
        $I->seeInOutput('gherkin:snippets');
    }

    public function defaultsTheValuesThatStepsReturn(CliTester $I): void
    {
        $I->writeProjectFile('tests/Steps/GrabCest.php', '<?php class GrabCest { function grabs(\Support\StepsTester $I) { $I->assertSame("", $I->grabSetting()); $I->clickSlowButton($I->clickSlowButton(1)); $I->grabStatus()->message(); $I->comment("done"); } function needsMore(\Support\StepsTester $I) { $I->grabDate()->format("c"); } function last(\Support\StepsTester $I) { $I->comment("reached the end"); } }');
        $I->runCodecept('dry-run', 'Steps', 'GrabCest');
        $I->seeSuccess();
        $I->seeInOutput('done');
        $I->seeInOutput('The rest depends on real results');
        $I->seeInOutput('reached the end');
    }

    public function writesScenariosAsText(CliTester $I): void
    {
        $I->runCodecept('g:scenarios', 'Web', '--path', 'doc');
        $I->seeSuccess();
        $I->assertSame("I WANT TO SHOWS THE ANSWER\n\nI am on page \"/\"\nI see \"42\"\n\n", $I->grabProjectFile('doc/Web/Home.shows_The_Answer.txt'));
        $I->runCodecept('generate:scenarios', 'web', '--path', 'doc', '--format', 'html');
        $I->assertStringContainsString('&quot;42&quot;</span><br/>', $I->grabProjectFile('doc/Web/Home.shows_The_Answer.html'));
    }

    public function writesScenariosOfCepts(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/FileExistsCept.php', "<?php\n\$I = new Support\UnitTester(\$scenario);\n\$I->wantTo('check config');\n\$I->assertFileExists(\$path);");
        $I->runCodecept('g:scenarios', 'Unit');
        $I->seeInOutput('* File_Exists generated');
        $I->assertSame("I WANT TO CHECK CONFIG\n\nI assert file exists \"\$path\"\n\n", $I->grabProjectFile('tests/_data/scenarios/Unit/File_Exists.txt'));
        $I->runCodecept('g:scenarios', 'Unit', '--single-file', '--format', 'html');
        $I->seeInOutput('* File_Exists rendered');
        $html = $I->grabProjectFile('tests/_data/scenarios/Unit.html');
        $I->assertStringStartsWith('<html><body><h3>', $html);
        $I->assertStringEndsWith('</body></html>', $html);
    }

    public function writesScenariosOfBlockedTests(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/LaterCept.php', "<?php\n// @skip\n\$I = new Support\UnitTester(\$scenario);\n\$I->wantTo('skip it');");
        $I->runCodecept('g:scenarios', 'Unit', '--single-file');
        $I->seeInOutput('* Later rendered');
        $I->assertStringContainsString("I WANT TO SKIP IT\n", $I->grabProjectFile('tests/_data/scenarios/Unit.txt'));
    }

    public function listsStepDefinitions(CliTester $I): void
    {
        $I->runCodecept('gherkin:steps', 'Features');
        $I->seeSuccess();
        $I->seeInOutput('I have product with :price price in my cart');
        $I->seeInOutput('Support\FeatureTester::haveProduct');
        $I->seeInOutput('Support\Shortcut::haveFreeProduct');
    }

    public function writesSnippetsThatMatch(CliTester $I): void
    {
        $I->writeProjectFile('tests/Features/more.feature', <<<'FEATURE'
            Feature: more
              Scenario: many kinds of steps
                Given I paid $1,600.50 to "Jane Doe" at 10:30
                And I paid $20 to "John" at 11:15
                When it's shipped to
                  | city |
                  | Lima |
                Then I see the note
                  """
                  Thanks
                  """
            FEATURE);
        $I->runCodecept('gherkin:snippets', 'Features');
        $I->seeSuccess();
        $I->seeInOutput("#[\Codeception\Attribute\When('I pay with a cheque')]");
        $I->seeInOutput("#[\Codeception\Attribute\Given('I paid :num1 to :arg1 at :num2::num3')]");
        $I->seeInOutput('public function iPaidToAt($num1, $arg1, $num2, $num3)');
        $I->seeInOutput('public function itsShippedTo(\Behat\Gherkin\Node\TableNode $table)');
        $I->seeInOutput('public function iSeeTheNote($arg1)');
        $I->assertSame(1, substr_count($I->grabOutput(), 'function iPaidToAt'));

        preg_match('~^ *#\[.*^ *}$~ms', $I->grabOutput(), $snippets);
        $actor = $I->grabProjectFile('tests/Support/FeatureTester.php');
        $I->writeProjectFile('tests/Support/FeatureTester.php', substr(rtrim($actor), 0, -1) . "$snippets[0]\n}\n");
        $I->runCodecept('gherkin:snippets', 'Features');
        $I->seeInOutput('All steps are defined');
        $I->runCodecept('run', 'Features', 'more.feature', '-v');
        $I->seeSuccess();
        $I->seeInOutput('Step `I paid :num1 to :arg1 at :num2::num3` is not defined');
    }

    public function limitsSnippetsToAPath(CliTester $I): void
    {
        $I->writeProjectFile('tests/Features/deep/more.feature', "Feature: more\n  Scenario: another\n    Given I am new here\n");
        foreach (['deep', 'deep/more.feature'] as $path) {
            $I->runCodecept('gherkin:snippets', 'Features', $path);
            $I->seeInOutput('public function iAmNewHere()');
            $I->dontSeeInOutput('I pay with a cheque');
        }
    }

    public function validatesConfiguration(CliTester $I): void
    {
        $I->runCodecept('config:validate', '-o', 'settings: shuffle: true');
        $I->seeSuccess();
        $I->seeInOutput('shuffle => true');
        $I->runCodecept('config:validate', 'web');
        $I->seeSuccess();
        $I->seeInOutput('actor => WebTester');
        $I->seeInOutput("url => http://127.0.0.1:{$I->grabPort()}");
        $I->writeProjectFile('tests/Web.suite.yml', "actor: [\n");
        $I->runCodecept('config:validate');
        $I->seeFailure();
        $I->seeInOutput('Web.suite.yml');
    }

    public function writesScenariosOfAllKindsIntoOneFile(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/buying.feature', "Feature: Buying\n  Scenario: Books\n    Given I have books\n");
        $I->writeProjectFile('tests/Unit/ShopCest.php', '<?php class ShopCest { function sells(Support\UnitTester $I) { $I->assertSame("book", new Name(1,  2)); } }');
        $I->runCodecept('build');
        $I->runCodecept('generate:scenarios', 'Unit', '--single-file', '--path', 'docs', '--format', 'html');
        $I->seeSuccess();
        $I->seeInOutput('rendered');
        $html = $I->grabProjectFile('docs/Unit.html');
        foreach (['I WANT TO BUYING: BOOKS', 'Given I have books', 'I WANT TO SELLS', '&quot;new Name(1, 2)&quot;'] as $text) {
            $I->assertStringContainsString($text, $html);
        }
        $I->assertStringNotContainsString('I WANT TO ADDS', $html, 'Test cases have no steps to show');
        $I->runCodecept('generate:scenarios', 'Unit', '--format', 'pdf');
        $I->seeFailure();
        $I->seeInOutput('Unknown format: pdf');
    }

    public function validatesAProjectWithoutSuites(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('codeception.yml', 'paths: {output: out}');
        $I->runCodecept('config:validate');
        $I->seeInOutput('no suites found');
    }

    public function returnsValuesOfTheRightType(CliTester $I): void
    {
        $I->writeProjectFile('tests/Support/Helper/Typed.php', <<<'PHP'
            <?php namespace Support\Helper;
            interface Named {}
            final class Sealed {}
            class Typed extends \Codeception\Module {
                public function grabSelf(): self { throw new \Exception(); }
                public function grabParent(): parent { throw new \Exception(); }
                public function grabSealed(): ?Sealed { throw new \Exception(); }
                public function grabNamed(): Named { throw new \Exception(); }
                public function grabBoth(): \Countable&\Traversable { throw new \Exception(); }
                public function grabEither(): int|string { throw new \Exception(); }
                public function grabList(): \ArrayObject&\Countable { throw new \Exception(); }
                public function grabDouble(): \PHPUnit\Framework\MockObject\MockObject&Named { throw new \Exception(); }
                public function grabObserver(): \SplObserver&\Countable { throw new \Exception(); }
                public function grabNamedList(): \ArrayObject&Named { throw new \Exception(); }
                public function grabNever(): Sealed&Named { throw new \Exception(); }
                public function grabDate(): \DateTime { throw new \Exception(); }
            }
            PHP);
        $I->writeProjectFile('tests/Unit.suite.yml', "actor: UnitTester\nmodules: {enabled: [\\Support\\Helper\\Typed]}");
        $I->writeProjectFile('tests/Unit/TypedCest.php', '<?php class TypedCest { function all(Support\UnitTester $I) { $I->grabSelf(); $I->grabParent(); $I->grabSealed(); $I->grabNamed(); $I->grabBoth(); $I->grabEither(); $I->grabDate(); $I->grabList(); $I->grabDouble(); $I->grabObserver()->count(); $I->grabNamedList(); $I->comment("done"); $I->grabNever(); } }');
        $I->runCodecept('dry-run', 'Unit', 'TypedCest');
        $I->seeSuccess();
        $I->seeInOutput("done\n I grab never\n\n The rest depends on real results");
    }

    public function suggestsPatternsWithTheSign(CliTester $I): void
    {
        $I->writeProjectFile('tests/Features/sign.feature', "Feature: A\n Scenario: B\n  When it is -5 on 2020-10-11\n");
        $I->runCodecept('gherkin:snippets', 'Features');
        $I->seeInOutput("'it is :num1 on :num2-:num3-:num4'");
    }

    public function namesSnippetsOfOtherAlphabets(CliTester $I): void
    {
        $I->writeProjectFile('tests/Features/ru.feature', "#language: ru\nФункционал: Сниппеты\n  Сценарий: Русский\n    Допустим я написал сценарий на языке \"RU_ru\"\n");
        $I->runCodecept('gherkin:snippets', 'Features', 'ru.feature');
        $I->seeInOutput("#[\Codeception\Attribute\Given('я написал сценарий на языке :arg1')]");
        $I->seeInOutput('public function step_62e20dc62($arg1)');
    }

    public function preparesTestsForADryRun(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/InjectedCest.php', '<?php class InjectedCest { private ArrayObject $list; protected function _inject(ArrayObject $list) { $this->list = $list; } function a(Support\UnitTester $I) { $I->assertCount(0, $this->list); } }');
        $I->runCodecept('dry-run', 'Unit', 'InjectedCest');
        $I->seeInOutput('I assert count 0,"ArrayObject"');
        $I->runCodecept('dry-run', 'Unit', 'CalculatorTest');
        $I->seeInOutput('Suite Unit has no scenarios to show');
    }

    public function callsNoModuleInADryRun(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Shop]}, step_decorators: [Quietly]}}");
        $I->writeProjectFile('classes.php', '<?php class Shop extends Codeception\Module { function buy() { echo "[bought]"; } }
            class Quietly extends Codeception\Step\Action implements Codeception\Step\GeneratedStep { static function getTemplate(Codeception\Util\Template $t): ?Codeception\Util\Template { return $t->place("action", "quietly" . ucfirst($t->getVar("action")))->place("step", "Quietly"); } function run(?Codeception\Lib\ModuleContainer $c = null) { $c->getModule("\\Shop")->buy(); return parent::run($c); } }
            class_alias("Quietly", "Codeception\\Step\\Quietly");');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a(UnitTester $I) { $I->quietlyBuy(); $I->comment("goes on"); } }');
        $I->runCodecept('dry-run', 'Unit');
        $I->seeInOutput('goes on');
        $I->dontSeeInOutput('[bought]');
    }

    public function suggestsPatternsForNumbersWithUnits(CliTester $I): void
    {
        $I->writeProjectFile('tests/Features/unit.feature', "Feature: A\n Scenario: B\n  When I weigh 3.5kg and 4 lb\n");
        $I->runCodecept('gherkin:snippets', 'Features', 'unit.feature');
        $I->seeInOutput("'I weigh 3.5kg and :num1 lb'");
        $I->seeInOutput('\PHPUnit\Framework\Assert::markTestIncomplete(');
    }

    public function describesActionsWithAliases(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {actor: UnitTester, modules: {enabled: [\\Shop]}}}");
        $I->writeProjectFile('classes.php', '<?php class Shop extends Codeception\Module { static array $aliases = ["buy" => "order"]; function order(): int { return 5; } }');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a(UnitTester $I) { $I->comment("got " . json_encode($I->buy())); } }');
        $I->runCodecept('dry-run', 'Unit');
        $I->seeSuccess();
        $I->seeInOutput('got 0');
    }
}

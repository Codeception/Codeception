<?php

declare(strict_types=1);

namespace Tests\Cli;

use Tests\Support\CliTester;
use Tests\Support\Helper\Codecept;

final class GherkinCest
{
    public function runsFeatures(CliTester $I): void
    {
        $I->runCodecept('run', 'Features', '--steps');
        $I->seeSuccess();
        $I->seeInOutput('checkout: several products');
        $I->seeInOutput('Signature: checkout:several products');
        $I->seeInOutput('Given i have product with $600 price in my cart');
        $I->seeInOutput('Tests: 5, Assertions: 4, Incomplete: 1.');
    }

    public function explainsUndefinedSteps(CliTester $I): void
    {
        $I->runCodecept('run', 'Features', '-v');
        $I->seeInOutput("Step definition for `I pay with a cheque` not found in contexts\nRun gherkin:snippets to define missing steps\n");
    }

    public function isOptional(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}, Features: {}}');
        $I->willPrepend('<?php (require ' . var_export(codecept_root_dir('vendor/autoload.php'), true) . ')->setPsr4("Behat\\\\Gherkin\\\\", []);');
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('generate:feature', 'Features', 'login');
        $I->seeSuccess();
        $I->seeInOutput('It needs behat/gherkin');
        $I->seeInOutput("\n  composer require --dev behat/gherkin\n");
        $I->runCodecept('run', 'Unit');
        $I->seeInOutput('OK (1 test, 1 assertion)');
        foreach ([['run', 'Features'], ['dry-run', 'Features'], ['gherkin:snippets', 'Features'], ['run']] as $arguments) {
            $I->runCodecept(...$arguments);
            $I->seeFailure();
            $I->seeInOutput("tests/Features/login.feature needs behat/gherkin, which Codeception 6 no longer installs. Run:\n");
            $I->seeInOutput("  composer require --dev behat/gherkin\n");
        }
    }

    public function treatsTagsAsGroups(CliTester $I): void
    {
        $I->runCodecept('run', 'Features', '-g', 'tables');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }

    public function findsContextsInADirectory(CliTester $I): void
    {
        $I->writeProjectFile('tests/Features.suite.yml', "modules: {enabled: [Asserts]}\nactor: FeatureTester\ngherkin: {contexts: {path: tests/Support/Steps, namespace_prefix: \\Support\\Steps}}");
        $I->writeProjectFile('tests/Support/Steps/Deep/Cart.php', '<?php namespace Support\Steps\Deep; class Cart { function __construct(private \Support\FeatureTester $I) {} #[\Codeception\Attribute\Given("a cart with :num books")] function cart($num) { $this->I->assertSame("3", $num); } }');
        $I->writeProjectFile('tests/Features/cart.feature', "Feature: Cart\n  Scenario: Books\n    Given a cart with 3 books\n");
        $I->runCodecept('run', 'Features', 'cart.feature', '--steps', '--xml');
        $I->seeSuccess();
        $I->seeInOutput('Given a cart with 3 books');
        $case = simplexml_load_string($I->grabProjectFile('tests/_output/report.xml'))->testsuite->testcase;
        $I->assertSame(['Cart: Books', 'Cart'], [(string) $case['name'], (string) $case['feature']]);
    }

    public function findsContextsAtAnyDepth(CliTester $I): void
    {
        $I->amInAProject('suites: {Features: {gherkin: {contexts: {path: tests/Steps, namespace_prefix: Steps}}}}');
        $I->willPrepend('<?php spl_autoload_register(static fn(string $class) => is_file($file = getcwd() . "/tests/" . strtr($class, "\\\\", "/") . ".php") && require $file);');
        $feature = '';
        foreach (['', 'A', 'A/B', 'A/B/C', 'A/B/C/D'] as $depth => $directory) {
            $namespace = rtrim('Steps\\' . strtr($directory, '/', '\\'), '\\');
            $I->writeProjectFile("tests/Steps/$directory/Context.php", "<?php namespace $namespace; class Context { /** @Given depth $depth */ function own() {} /** @Given I am here */ function here() { echo '[$depth]'; } }");
            $feature .= "\n  Given depth $depth";
        }
        $I->linkProjectFile('tests/Steps/A', 'tests/Steps/A/B/Again');
        $I->writeProjectFile('tests/Features/a.feature', "Feature: A\n Scenario: B$feature\n  And I am here");
        $I->runCodecept('run');
        $I->seeInOutput('[4]');
        $I->seeInOutput('OK (1 test');
        $I->runCodecept('run', '-v', '-o', 'suites: {Features: {gherkin: {contexts: {path: missing}}}}');
        $I->seeInOutput('Step definition for `depth 0` not found in contexts');
    }

    public function selectsContextsByTagsOfTables(CliTester $I): void
    {
        $I->amInAProject('suites: {Features: {actor: null, gherkin: {contexts: {default: [Usual], role: {buyer: [Usual]}, tag: {special: [Special]}}}, bootstrap: ../contexts.php}}');
        $I->writeProjectFile('tests/contexts.php', '<?php class Usual { /** @When I pay :n */ function pay($n) { echo "[usual $n]"; } } class Special { /** @When I pay :n */ function pay($n) { echo "[special $n]"; } }');
        $I->writeProjectFile('tests/Features/a.feature', "Feature: A\n As a buyer\n\n Scenario Outline: B\n  When I pay <n>\n  Examples:\n   | n |\n   | 1 |\n  @special\n  Examples:\n   | n |\n   | 2 |\n");
        $I->runCodecept('run');
        $I->seeInOutput('[usual 1]');
        $I->seeInOutput('[special 2]');
        $I->runCodecept('run', '-g', 'special');
        $I->seeInOutput('OK (1 test');
    }

    public function printsWhatFeaturesSay(CliTester $I): void
    {
        $I->writeProjectFile('tests/Features/wrong.feature', "Feature: Wrong\n  Scenario: total\n    Given I have product with $0 price in my cart\n    And I have product with $0 price in my cart\n    Then my order amount is 5\n");
        $I->runCodecept('run', 'Features', '--steps');
        $I->seeInOutput(" In order to buy products\n As a customer\n");
        $I->seeInOutput(" Given i have products in my cart\n   | name | price |\n   | Book | 5     |\n");
        $I->seeInOutput("\n And i have product with");
        $I->seeInOutput(" Step  My order amount is 5\n Fail  Failed asserting that 0.0 matches expected 5.0.");
        $I->seeInOutput('$I->assertEqualsWithDelta(5,0,0.001) at tests/Support/FeatureTester.php:44');
    }

    public function passesTextOfAnyLength(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {Unit: {gherkin: {contexts: {default: [Steps]}}}}");
        $I->writeProjectFile('classes.php', '<?php class Steps { /** @Given I print :text */ function prints($text) { echo "[$text]"; } }');
        $I->writeProjectFile('tests/Unit/a.feature', "Feature: A\n Scenario: B\n  Given I print \"one line\"\n  And I print\n   \"\"\"\n   First line\n   Second line\n   \"\"\"\n");
        $I->runCodecept('run');
        $I->seeInOutput('[one line]');
        $I->seeInOutput("[First line\nSecond line]");
    }

    public function keepsEqualStepsOfSuitesApart(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nsuites: {A: {gherkin: {contexts: {default: [Prints]}}}, B: {gherkin: {contexts: {default: [Shouts]}}}, C: {gherkin: {contexts: {default: [Prints]}}}}");
        $I->writeProjectFile('classes.php', '<?php class Prints { /** @Given I print :text */ function prints($text) { echo "[$text]"; } } class Shouts { /** @Given I print :text */ function shouts($text) { echo "[$text!]"; } }');
        foreach (['A', 'B', 'C'] as $suite) {
            $text = static fn(string $text) => " Given I print\n   \"\"\"\n   $text\n   \"\"\"\n";
            $I->writeProjectFile("tests/$suite/a.feature", "Feature: A\n Scenario: B\n {$text('one')} {$text('two')}  Given I print \"\"\n Scenario: C\n {$text('three')}");
        }
        $I->runCodecept('run');
        $I->assertSame(['[one][two][][three]', '[one!][two!][!][three!]', '[one][two][][three]'], array_map(static fn(string $suite) => implode('', preg_match_all('~\[\w*!?\]~', $suite, $match) ? $match[0] : []), array_slice(explode(' Tests (', $I->grabOutput()), 1)));
    }

    public function showsStepsThatNeedText(CliTester $I): void
    {
        $I->writeProjectFile('tests/Features/note.feature', "Feature: Note\n  Scenario: Text\n    Given I have a note\n      \"\"\"\n      Thanks\n      \"\"\"\n");
        $I->runCodecept('run', 'Features', 'note.feature', '-v');
        $I->seeInOutput('Step definition for `I have a note ""` not found in contexts');
    }

    public function namesAnUndefinedStepOnce(CliTester $I): void
    {
        $I->writeProjectFile('tests/Features/twice.feature', "Feature: Twice\n  Scenario: a\n    Given I fly\n    And I fly\n");
        $I->runCodecept('run', 'Features', 'twice.feature', '-v');
        $I->assertSame(1, substr_count($I->grabOutput(), 'Step definition for `I fly` not found in contexts'));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Test;

use Codeception\Attribute\Given;
use Codeception\Attribute\Then;
use Codeception\Attribute\When;
use Codeception\Exception\ConfigurationException;
use Codeception\Exception\ParseException;
use Codeception\Exception\TestParseException;
use Codeception\Test\Gherkin;
use Codeception\Test\Loader\Gherkin as Loader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\UnitTestCase;

final class GherkinTest extends UnitTestCase
{
    public static function steps(): iterable
    {
        yield 'text' => ['I have :name', 'I have "a book"', ['a book']];
        yield 'quotes within text' => ['I have :name', 'I have "a \"b\""', ['a \"b\"']];
        yield 'placeholder in quotes' => ['I have ":name"', 'I have "a \"b\""', ['a \"b\"']];
        yield 'more than the pattern' => ['I have :name', 'I have "a" and "b"', null];
        yield 'currency apart from the price' => ['it costs :price', 'it costs 3.5 $', null];
        yield 'word instead of a currency' => ['it costs :price', 'it costs 3.5euro', null];
        yield 'empty text' => ['I have :name', 'I have ""', ['']];
        yield 'number' => ['I have :num books', 'I have 5 books', ['5']];
        yield 'negative decimal' => ['it is :num degrees', 'it is -1.5 degrees', ['-1.5']];
        yield 'price' => ['it costs :price', 'it costs $1,000.50', ['1,000.50']];
        yield 'price in pounds' => ['it costs :price', 'it costs £3.5', ['3.5']];
        yield 'currency after the price' => ['it costs :price', 'it costs 3.5$', ['3.5']];
        yield 'price in quotes' => ['it costs :price €', 'it costs "1,5" €', ['1,5']];
        yield 'number in quotes' => ['I have :num cow(s)', 'I have "1" cow', ['1']];
        yield 'price in euros' => ['it costs :price', 'it costs 10€', ['10']];
        yield 'percentage' => ['it is :part off', 'it is 10% off', ['10']];
        yield 'unquoted text' => ['I have :name', 'I have books', null];
        yield 'several' => ['I move :a to :b', 'I move "x" to 2', ['x', '2']];
        yield 'optional ending' => ['I have :num cow(s)', 'I have 1 cow', ['1']];
        yield 'letters in brackets' => ['I set the weight (kg) to :num', 'I set the weight (kg) to 5', ['5']];
        yield 'optional word' => ['I see (a) shop', 'I see a shop', []];
        yield 'optional ending in use' => ['I have :num cow(s)', 'I have 2 cows', ['2']];
        yield 'alternatives' => ['I click/press :button', 'I press "OK"', ['OK']];
        yield 'alternatives at the beginning' => ['click/press :button', 'press "OK"', ['OK']];
        yield 'alternatives with an underscore' => ['I_a/b', 'b', []];
        yield 'alternatives with an umlaut' => ['I aö/b', 'I b', []];
        yield 'optional word at the beginning' => ['(I) pay', 'I pay', []];
        yield 'no alternative' => ['I click/press :button', 'I touch "OK"', null];
        yield 'special characters' => ['is it #1 (really)?', 'is it #1 (really)?', []];
        yield 'address' => ['I open http://a/b', 'I open http://a/b', []];
        yield 'nothing but the whole step' => ['I have :num', 'Now I have 1', null];
        yield 'regular expression' => ['/^I have (\w+) books?$/i', 'i have many books', ['many']];
        yield 'modifiers in upper case' => ['/^I have (.+) books?$/iuD', 'I have many books', ['many']];
        yield 'unicode' => ['Ich öffne die Tür(en)', 'Ich öffne die Türen', []];
    }

    #[DataProvider('steps')]
    public function testMatchesSteps(string $pattern, string $step, ?array $expected): void
    {
        $isMatch = preg_match(new Loader()->makePlaceholderPattern($pattern), $step, $match);
        self::assertSame($expected === null ? 0 : 1, $isMatch);
        $isMatch && self::assertSame($expected, array_slice($match, 1));
        $leadingWords = new \ReflectionMethod(Gherkin::class, 'leadingWordsOf')->invoke(null, $pattern);
        $isMatch && self::assertStringStartsWith("|$leadingWords", "|$step");
    }

    #[TestWith(['I have :num books', 'I have '])]
    #[TestWith(['I have 5 books', 'I have 5 '])]
    #[TestWith(['I click/press :button', 'I '])]
    #[TestWith(['I have item(s) here', 'I have '])]
    #[TestWith(['A_b/c', ''])]
    #[TestWith([':num books', ''])]
    #[TestWith(['/^I have (.+)$/', ''])]
    #[TestWith(['', ''])]
    public function testFindsLeadingWordsOfPatterns(string $pattern, string $expected): void
    {
        self::assertSame($expected, new \ReflectionMethod(Gherkin::class, 'leadingWordsOf')->invoke(null, $pattern));
    }

    /** @return Gherkin[] */
    private function load(string $feature, array $settings = []): array
    {
        $loader = new Loader($settings + ['gherkin' => ['contexts' => ['default' => [ShopContext::class]]]]);
        $loader->loadTests($this->write('shop.feature', $feature));
        return $loader->getTests();
    }

    public function testReadsScenarios(): void
    {
        $tests = $this->load(<<<'FEATURE'
            @shop
            Feature: Buying
              Background:
                Given I have 5 books

              @fast @important
              Scenario: Buy one
                When I buy "Dune"
                Then I see a receipt

              Scenario Outline: Buy many
                When I buy "<title>"
                Examples:
                  | title | price |
                  | Emma  | 5     |
                  | Ulysses | 9   |
            FEATURE);
        self::assertSame(['Buying: Buy one', 'Buying: Buy many | Emma, 5', 'Buying: Buy many | Ulysses, 9'], array_map(static fn(Gherkin $test) => $test->toString(), $tests));
        self::assertSame(['Buy one', 'Buy many | Emma, 5'], array_map(static fn(Gherkin $test) => $test->getMetadata()->getName(), array_slice($tests, 0, 2)));
        self::assertEqualsCanonicalizing(['shop', 'fast', 'important'], $tests[0]->getMetadata()->getGroups());
        self::assertSame([false, true], [$tests[0]->getMetadata()->isBlocked(), str_ends_with($tests[0]->getFileName(), 'shop.feature')]);
    }

    public function testReadsRulesAndDescriptions(): void
    {
        [$first, $second, $third] = $this->load(<<<'FEATURE'
            Feature: Buying
              Background:
                Given I have 5 books

              @cash
              Rule: Books cost money
                Background:
                  Given I have 1 books

                @fast
                Scenario: Buy one
                  Only once a day
                  When I buy "Dune"

              Rule: Nobody buys nothing
                Scenario Outline: Buy many
                  All at once
                  When I buy "<title>"
                  Examples: famous ones
                    | title     |
                    | Emma\nAda |
                Scenario: Look around
            FEATURE);
        self::assertSame(['Buy one', 'Buy many | Emma\nAda', 'Look around'], [$first->getScenarioTitle(), $second->getScenarioTitle(), $third->getScenarioTitle()]);
        self::assertEqualsCanonicalizing(['cash', 'fast'], $first->getMetadata()->getGroups());
        self::assertSame("I WANT TO BUYING: BUY ONE\n\nOnly once a day\nGiven I have 5 books\nGiven I have 1 books\nWhen I buy \"Dune\"\n\n", $first->getScenarioText());
        self::assertStringStartsWith("I WANT TO BUYING: BUY MANY | EMMA\\NADA\n\nAll at once\n", $second->getScenarioText());
        self::assertSame([[], []], [$second->getMetadata()->getGroups(), $second->undefinedSteps()]);
    }

    public function testStepsTakeTextAndTables(): void
    {
        [$test] = $this->load("Feature: A\n Scenario: B\n  Given I have 5 books\n   \"\"\"\n   \\\"\\\"\\\"\n   \"\"\"\n   | a |\n");
        self::assertStringEndsWith("Given I have 5 books\n   \"\"\"\n   \"\"\"\n   \"\"\"\n   | a |\n\n", $test->getScenarioText());
    }

    public function testNoticesUndefinedAndAmbiguousSteps(): void
    {
        [$undefined, $ambiguous] = $this->load("Feature: A\n Scenario: B\n  Given I fly\n  And I swim\n Scenario: C\n  Given I pay 5\n");
        self::assertStringContainsString('`I fly` not found', $undefined->getMetadata()->getIncomplete());
        self::assertStringContainsString('`I swim` not found', $undefined->getMetadata()->getIncomplete());
        self::assertStringContainsString('Ambiguous step: `I pay 5` matches multiple definitions', $ambiguous->getMetadata()->getIncomplete());
        self::assertStringMatchesFormat('%A- %s (%sShopContext:pay)%w- %s (%sShopContext:payFive)', $ambiguous->getMetadata()->getIncomplete());
    }

    public function testChoosesContexts(): void
    {
        $contexts = ['default' => [ShopContext::class], 'tag' => ['admin' => [AdminContext::class]], 'role' => ['manager' => [AdminContext::class]]];
        $isKnown = fn(string $feature) => !$this->load($feature, ['gherkin' => ['contexts' => $contexts]])[0]->getMetadata()->isBlocked();
        self::assertFalse($isKnown("Feature: A\n Scenario: B\n  Given I open the shop\n"));
        self::assertTrue($isKnown("Feature: A\n @admin\n Scenario: B\n  Given I open the shop\n"));
        self::assertTrue($isKnown("@admin\nFeature: A\n Scenario: B\n  Given I open the shop\n  Then I have 1 books\n"));
        self::assertTrue($isKnown("Feature: A\n As a manager\n I want to work\n Scenario: B\n  Given I open the shop\n"));
        self::assertSame(['default', 'tag:admin', 'role:manager'], array_keys(new Loader(['gherkin' => ['contexts' => $contexts]])->getSteps()));
    }

    public function testReadsOtherLanguages(): void
    {
        [$test] = $this->load("# language: de\nFunktionalität: Einkaufen\n  Szenario: Eines\n    Angenommen I have 5 books\n");
        self::assertSame(['Einkaufen: Eines', false], [$test->toString(), $test->getMetadata()->isBlocked()]);
    }

    #[TestWith(["@fast @very slow\nFeature: A\n", 'whitespace'])]
    #[TestWith(["# language: klingon\nFeature: A\n", 'klingon'])]
    public function testRejectsWhatOtherParsersReject(string $feature, string $message): void
    {
        $this->expectException(TestParseException::class);
        $this->expectExceptionMessageMatches("~shop\.feature'\n.*$message~i");
        $this->load($feature);
    }

    public function testExplainsMistakes(): void
    {
        $mistakes = [
            TestParseException::class => fn() => $this->load("Feature: A\n Scenario: B\n  Given a\n  nonsense\n"),
            ConfigurationException::class => fn() => $this->load("Feature: A\n Scenario: B\n  Given I x", ['gherkin' => ['contexts' => ['default' => ['MissingContext']]]]),
            ParseException::class => fn() => $this->load("Feature: A\n Scenario: B\n  Given I x", ['gherkin' => ['contexts' => ['default' => [BrokenContext::class]]]]),
        ];
        foreach ($mistakes as $class => $load) {
            try {
                $load();
                self::fail("$class should have been thrown");
            } catch (TestParseException | ConfigurationException | ParseException $e) {
                self::assertInstanceOf($class, $e);
            }
        }
    }
}

class ShopContext
{
    #[Given('I have :num books')]
    #[When('I buy :title')]
    #[Then('/^I see (a|the) receipt$/')]
    public function any(): void
    {
    }

    /** @Given I pay :price */
    public function pay(): void
    {
    }

    #[When('I pay 5')]
    public function payFive(): void
    {
    }
}

class AdminContext
{
    #[Given('I open the shop')]
    public function open(): void
    {
    }
}

class BrokenContext
{
    #[Given('/I (x/')]
    public function broken(): void
    {
    }
}

<?php

declare(strict_types=1);

namespace Tests\Cli;

use Tests\Support\CliTester;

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
        $I->seeInOutput('Step definition for `I pay with a cheque` not found in contexts');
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
}

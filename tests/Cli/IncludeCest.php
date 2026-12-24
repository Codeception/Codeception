<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\ExampleRow;
use Codeception\Attribute\Examples;
use Codeception\Example;
use Tests\Support\CliTester;
use Tests\Support\Helper\Codecept;

final class IncludeCest
{
    public function _before(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('codeception.yml', "include: [packages/shop]\nsuites: {Unit: {path: Unit}}\npaths: {tests: tests, output: out}");
        $this->writeTest($I, 'tests/Unit/Root', '', 'passes');
        $I->writeProjectFile('packages/shop/codeception.yml', "namespace: Shop\ninclude: ['parts/*']\nsuites: {Unit: {path: Unit}, Api: {path: Api}}");
        $this->writeTest($I, 'packages/shop/tests/Unit/Shop', 'Shop', 'passes');
        $this->writeTest($I, 'packages/shop/tests/Api/Order', 'Shop', 'fails');
        $I->writeProjectFile('packages/shop/parts/cart/codeception.yml', "namespace: Cart\nsuites: {Unit: {path: Unit, actor: UnitTester}}");
        $this->writeTest($I, 'packages/shop/parts/cart/tests/Unit/Cart', 'Cart', 'passes');
    }

    private function writeTest(CliTester $I, string $name, string $namespace, string $method): void
    {
        $I->writeProjectFile("{$name}Test.php", '<?php ' . ($namespace ? "namespace $namespace; " : '') . 'class ' . basename($name)
            . "Test extends \\PHPUnit\\Framework\\TestCase { function test$method() { \$this->assertTrue(" . ($method === 'passes' ? 'true' : 'false') . '); } }');
    }

    public function runsProjectsAtAnyDepth(CliTester $I): void
    {
        $I->runCodecept('run');
        $I->seeInOutput('[Shop]: tests from');
        $I->seeInOutput('[Cart]: tests from');
        $I->seeInOutput('Tests: 4, Assertions: 4, Failures: 1.');
        $I->runCodecept('run', '*::Unit,*::Api');
        $I->seeInOutput('Tests: 3, Assertions: 3, Failures: 1.');
        $I->runCodecept('run', 'packages/shop/tests/Unit/ShopTest.php');
        $I->dontSeeInOutput('tests from');
    }

    #[ExampleRow(['Unit'], ['RootTest'])]
    #[ExampleRow(['*::Unit'], ['ShopTest', 'CartTest'])]
    #[ExampleRow(['Unit,*::Unit'], ['RootTest', 'ShopTest', 'CartTest'])]
    #[ExampleRow(['Cart::Unit'], ['CartTest'])]
    #[ExampleRow(['packages/shop::Unit'], ['ShopTest'])]
    #[ExampleRow(['Shop::unit,Cart::Unit'], ['ShopTest', 'CartTest'])]
    #[ExampleRow(['packages/shop/parts/cart/tests/Unit/CartTest.php'], ['CartTest'])]
    #[ExampleRow(['packages/shop/parts/cart/tests/Unit/CartTest.php:other'], [])]
    #[ExampleRow(['packages/shop/tests/Unit'], ['ShopTest'])]
    #[ExampleRow(['--skip', 'Other,Api'], ['RootTest', 'ShopTest', 'CartTest'])]
    public function selectsProjects(CliTester $I, Example $example): void
    {
        [$arguments, $expected] = $example;
        $I->runCodecept('run', ...$arguments);
        $I->seeSuccess();
        preg_match_all('~^✔ (?:\w+\\\\)?(\w+)~mu', $I->grabOutput(), $tests);
        $I->assertSame($expected, $tests[1]);
    }

    #[Examples(['Typo'], "Suite 'Typo' could not be found")]
    #[Examples(['Unit,Typo'], "Suite 'Typo' could not be found")]
    #[Examples(['*::Typo'], "Suite '*::Typo' could not be found")]
    #[Examples(['Typo::Unit'], "Suite 'Typo::Unit' could not be found")]
    #[Examples(['--skip', 'Unit', '--skip', 'Api'], 'There are no suites to run')]
    public function failsWhenNothingIsSelected(CliTester $I, Example $example): void
    {
        $I->runCodecept('run', ...$example[0]);
        $I->seeFailure();
        $I->seeInOutput($example[1]);
    }

    public function observesIncludedProjectsWithTheExtensionsOfTheRoot(CliTester $I): void
    {
        $I->writeProjectFile('codeception.yml', "include: [packages/shop]\npaths: {output: out}\nextensions: {enabled: [Codeception\\Extension\\RunFailed]}");
        $I->runCodecept('run');
        $I->seeFailure();
        $I->assertSame('packages/shop/tests/Api/OrderTest.php:testfails', $I->grabProjectFile('out/failed'));
        $I->writeProjectFile('out/failed', '');
        $I->runCodecept('run', 'packages/shop/tests');
        $I->assertSame('packages/shop/tests/Api/OrderTest.php:testfails', $I->grabProjectFile('out/failed'));
        $I->runCodecept('run', '-g', 'failed');
        $I->seeInOutput('Tests: 1, Assertions: 1, Failures: 1.');
        $I->seeInOutput('OrderTest');
    }

    public function printsWithTheReporterOfTheRoot(CliTester $I): void
    {
        $I->runCodecept('run', '--ext', 'dotReporter', '--skip', 'Api');
        $I->seeSuccess();
        $I->assertSame(3, preg_match_all('~^\.$~m', $I->grabOutput()));
        $I->dontSeeInOutput('✔');
        $I->assertSame(1, substr_count($I->grabOutput(), 'Time:'));
    }

    public function buildsAndCleansAllProjects(CliTester $I): void
    {
        $I->runCodecept('build');
        $I->seeSuccess();
        $I->grabProjectFile('packages/shop/parts/cart/tests/_support/UnitTester.php');
        $I->writeProjectFile('packages/shop/parts/cart/tests/_output/old.txt', 'x');
        $I->writeProjectFile('out/old.txt', 'x');
        $I->runCodecept('clean');
        $I->seeSuccess();
        $I->dontSeeProjectFile('packages/shop/parts/cart/tests/_output/old.txt');
        $I->dontSeeProjectFile('out/old.txt');
    }

    public function findsProjectsBelowAMask(CliTester $I): void
    {
        $I->writeProjectFile('codeception.yml', "include: ['pack*']");
        $I->writeProjectFile('packages/shop/vendor/other/codeception.yml', "namespace: Other\nsuites: {Unit: {path: Unit}}");
        $I->runCodecept('run', '*::Unit');
        $I->seeInOutput('OK (2 tests, 2 assertions)');
        $I->dontSeeInOutput('[Other]');
        $I->writeProjectFile('codeception.yml', "include: ['pack*/*op']");
        $I->writeProjectFile('packages/other/codeception.yml', 'suites: {Unit: {}}');
        $I->runCodecept('run', '*::Unit');
        $I->seeInOutput('OK (2 tests');
        $I->dontSeeInOutput('[other]');
    }

    public function complainsAboutMissingProjects(CliTester $I): void
    {
        $I->writeProjectFile('codeception.yml', 'include: [packages/shopp]');
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput('packages/shopp');
    }

    public function reportsIncludedProjects(CliTester $I): void
    {
        $I->amInAProject("include: [part]\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->writeProjectFile('part/codeception.yml', "namespace: Shop\nsuites: {Unit: {actor: UnitTester}}");
        $I->writeProjectFile('part/tests/Unit/BTest.php', '<?php class BTest extends PHPUnit\Framework\TestCase { function testB() ' . Codecept::PASS . ' }');
        $I->runCodecept('run', '--xml', '--html');
        $I->seeInOutput('Shop.Unit Tests (1)');
        $xml = simplexml_load_string($I->grabProjectFile('out/report.xml'));
        $I->assertSame(['Unit', 'Shop.Unit'], array_map(static fn($suite) => (string) $suite['name'], $xml->xpath('testsuite')));
        $I->assertStringContainsString('Shop.Unit Tests', $I->grabProjectFile('out/report.html'));
        $I->runCodecept('build');
        $I->seeInOutput('Shop\UnitTesterActions.php generated successfully');
        $I->runCodecept('clean');
        $I->seeInOutput('part/tests/_output');
        $I->seeInOutput('Done');
    }

    public function ignoresMissingProjectsForAFile(CliTester $I): void
    {
        $I->amInAProject("include: [missing]\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->runCodecept('run', 'tests/Unit/ATest.php');
        $I->seeInOutput('OK (1 test');
    }

    public function runsProjectsWithTwoConfigurationFilesOnce(CliTester $I): void
    {
        $I->amInAProject('include: [packs/*, packs/a]');
        foreach (['codeception.yml', 'codeception.dist.yml'] as $file) {
            $I->writeProjectFile("packs/a/$file", 'suites: {Unit: {}}');
        }
        $I->writeProjectFile('packs/a/tests/Unit/ATest.php', '<?php class ATest extends PHPUnit\Framework\TestCase { function testA() ' . Codecept::PASS . ' }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test,');
    }

    public function runsProjectsOnlyOnce(CliTester $I): void
    {
        $I->amInAProject("include: [a, b]\nsuites: {}");
        $I->writeProjectFile('a/codeception.yml', "include: [../b]\nsuites: {}");
        $I->writeProjectFile('b/codeception.yml', 'suites: {Unit: {}}');
        $I->writeProjectFile('b/tests/Unit/BTest.php', '<?php class BTest extends PHPUnit\Framework\TestCase { function testB() ' . Codecept::PASS . ' }');
        $I->runCodecept('run');
        $I->seeInOutput('OK (1 test');
    }

    public function runsOnlyIncludedProjects(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('all.yml', "include: [app]\npaths: {output: out}");
        $I->writeProjectFile('codeception.yml', '');
        $I->writeProjectFile('app/codeception.yml', 'suites: {Unit: {actor: UnitTester, modules: {enabled: [Asserts]}}}');
        foreach (['tests/Unit/RootTest', 'app/tests/Unit/AppTest'] as $file) {
            $I->writeProjectFile("$file.php", '<?php class ' . basename($file) . ' extends PHPUnit\Framework\TestCase { function testIt() ' . Codecept::PASS . ' }');
        }
        $I->writeProjectFile('tests/Unit.suite.yml', '');
        $I->runCodecept('run', '-c', 'all.yml');
        $I->seeInOutput('AppTest');
        $I->seeInOutput('OK (1 test');
        unlink($I->grabProjectFiles('codeception.yml')[0]);
        $I->runCodecept('build', '-c', 'all.yml', '-o', 'modules: enabled: [Codeception\Module\PhpBrowser: {url: "http://localhost"}]');
        $I->seeSuccess();
        $I->assertStringContainsString('function amOnPage', $I->grabProjectFile('app/tests/_support/_generated/UnitTesterActions.php'));
        $I->runCodecept('run', '-c', 'all.yml', '-o', 'bootstrap: false', '-o', 'namespace: Other');
        $I->seeInOutput('OK (1 test');
        $I->dontSeeInOutput('Other');
    }

    public function namesProjectsWithoutNamespaceByTheirDirectory(CliTester $I): void
    {
        $I->amInAProject("include: ['packages/*/codeception.yml']");
        foreach (['a', 'b'] as $name) {
            $I->writeProjectFile("packages/$name/codeception.yml", 'suites: {Unit: {}}');
            $this->writeTest($I, "packages/$name/tests/Unit/$name", '', 'passes');
        }
        $I->runCodecept('run', 'packages/a::Unit');
        $I->seeInOutput('OK (1 test');
        $I->seeInOutput('[packages/a]: tests from');
    }

    public function expectsAConfigurationInEachIncludedDirectory(CliTester $I): void
    {
        $I->amInAProject("include: [part]\nsuites: {Unit: {}}");
        $this->writeTest($I, 'tests/Unit/Root', '', 'passes');
        $I->writeProjectFile('part/readme.md', '');
        $I->runCodecept('run');
        $I->seeFailure();
        $I->assertMatchesRegularExpression('~Your configuration file `\S+/part` could not be found~', $I->grabOutput());
    }
}

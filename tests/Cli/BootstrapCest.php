<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Codeception\Template\Bootstrap;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\CliTester;

final class BootstrapCest
{
    public function _before(CliTester $I): void
    {
        $I->amInAnEmptyProject();
    }

    public function createsAProjectThatRuns(CliTester $I): void
    {
        $I->runCodecept('bootstrap');
        $I->seeSuccess();
        $config = Yaml::parse($I->grabProjectFile('codeception.yml'));
        $I->assertSame(['Tests', 'Support'], [$config['namespace'], $config['support_namespace']]);
        $I->assertSame('tests/Support/Data', $config['paths']['data']);
        foreach (['Acceptance', 'Functional', 'Unit'] as $suite) {
            $I->assertSame("{$suite}Tester", Yaml::parse($I->grabProjectFile("tests/$suite.suite.yml"))['actor']);
            $I->assertStringContainsString('namespace Tests\Support;', $I->grabProjectFile("tests/Support/{$suite}Tester.php"));
            $I->assertStringContainsString('@method void expectTo($prediction)', $I->grabProjectFile("tests/Support/{$suite}Tester.php"));
        }
        $I->runCodecept('generate:cest', 'Unit', 'First');
        $I->runCodecept('run');
        $I->seeSuccess();
        $I->seeInOutput('✔ FirstCest: Try to test');
    }

    public function refusesToOverwriteAProject(CliTester $I): void
    {
        $I->runCodecept('bootstrap');
        $I->runCodecept('bootstrap');
        $I->seeFailure();
        $I->seeInOutput('already');
    }

    public function acceptsOptions(CliTester $I): void
    {
        $I->runCodecept('bootstrap', 'packages/shop', '--namespace', 'Shop', '--actor', 'Wizard');
        $I->seeSuccess();
        $I->assertStringContainsString('namespace Shop\Support;', $I->grabProjectFile('packages/shop/tests/Support/UnitWizard.php'));
        $I->runCodecept('bootstrap', 'bare', '--empty');
        $I->seeSuccess();
        $I->dontSeeProjectFile('bare/tests/Unit.suite.yml');
        $I->runCodecept('run', '-c', 'bare');
        $I->seeFailure();
        $I->seeInOutput('There are no suites to run');
    }

    #[Examples('Acceptance', ['', 'none', 'http://shop.test'], 'Tester', 'LoginCest.php', "- PhpBrowser:\n                    url: http://shop.test")]
    #[Examples('Acceptance', ['', '', ''], 'Tester', 'LoginCest.php', 'browser: chrome')]
    #[Examples('Api', ['', 'http://shop.test/api'], 'Tester', 'ApiCest.php', 'url: http://shop.test/api')]
    #[Examples('unit', ['', 'y'], 'Tester', null, '- Asserts')]
    #[Examples('unit', ['', ''], null, null, 'shuffle: true')]
    public function setsUpASingleSuite(CliTester $I, Example $example): void
    {
        [$template, $answers, $suffix, $test, $config] = $example;
        $suite = ucfirst($template);
        $I->willType(...$answers);
        $I->runCodecept('init', $template, '--namespace', 'Shop\Tests');
        $I->seeSuccess();
        $yaml = $I->grabProjectFile('codeception.yml');
        $I->assertStringContainsString($config, $yaml);
        $settings = Yaml::parse($yaml);
        $I->assertSame(['Shop\Tests', 'tests', 'tests/_output'], [$settings['namespace'], $settings['paths']['tests'], $settings['paths']['output']]);
        $I->grabProjectFile('tests/_output/.gitignore');
        if ($suffix) {
            $I->assertStringContainsString('namespace Shop\Tests\Support;', $I->grabProjectFile("tests/Support/$suite$suffix.php"));
        } else {
            $I->dontSeeProjectFile('tests/Support/UnitTester.php');
        }
        $test && token_get_all($I->grabProjectFile("tests/$test"), TOKEN_PARSE);
        $I->runCodecept('config:validate');
        $I->seeSuccess();
        $I->seeInOutput("suites: $suite");
        $I->writeProjectFile('src/OtherTest.php', '<?php class OtherTest extends PHPUnit\Framework\TestCase { function testOther() { $this->fail(); } }');
        if ($template === 'unit') {
            $I->writeProjectFile('tests/SumTest.php', '<?php namespace Shop\Tests; class SumTest extends \Codeception\Test\Unit { function testSum() { $this->assertSame(2, 1 + 1); } }');
            $I->runCodecept('run');
            $I->seeInOutput('OK (1 test, 1 assertion)');
        }
    }

    public function offersToInstallModules(CliTester $I): void
    {
        $I->writeProjectFile('composer.json', '{}');
        $I->willType('', '', 'n');
        $I->runCodecept('init', 'Api');
        $I->seeSuccess();
        $I->seeInOutput('Run `composer require --dev codeception/module-rest`? (Y/n)');
        $I->assertSame('{}', $I->grabProjectFile('composer.json'));
        $I->grabProjectFile('tests/Support/ApiTester.php');
    }

    public function setsUpAnotherDirectory(CliTester $I): void
    {
        $I->willType('checks', '');
        $I->runCodecept('init', 'unit', '--path', 'packages/shop');
        $I->seeSuccess();
        $I->seeInOutput('codecept run -c packages/shop');
        $I->grabProjectFile('packages/shop/checks/_output/.gitignore');
    }

    public function explainsUnknownTemplates(CliTester $I): void
    {
        $I->runCodecept('init', 'Unknown');
        $I->seeFailure();
        $I->seeInOutput('Template Unknown does not exist');
    }

    public function ignoresGeneratedFiles(CliTester $I): void
    {
        $I->runCodecept('bootstrap', '-s', 'Shop');
        foreach (['tests/_output', 'tests/Support/_generated'] as $directory) {
            $I->assertSame("*\n!.gitignore\n", $I->grabProjectFile("$directory/.gitignore"));
        }
        $I->dontSeeProjectFile('tests/_output/.gitkeep');
        $I->grabProjectFile('tests/Support/Data/.gitkeep');
        $I->assertStringContainsString("namespace: Shop\n", $I->grabProjectFile('codeception.yml'));
        $I->runCodecept('clean');
        $I->grabProjectFile('tests/_output/.gitignore');
    }

    #[Examples('bootstrap')]
    #[Examples(Bootstrap::class)]
    public function bootstrapsFromATemplate(CliTester $I, Example $example): void
    {
        $I->runCodecept('init', $example[0]);
        $I->seeSuccess();
        foreach (['Acceptance', 'Functional', 'Unit'] as $suite) {
            $I->grabProjectFile("tests/$suite.suite.yml");
            $I->grabProjectFile("tests/Support/{$suite}Tester.php");
        }
    }
}

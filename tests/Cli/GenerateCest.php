<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Tests\Support\CliTester;

final class GenerateCest
{
    public function _before(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->runCodecept('bootstrap');
    }

    #[Examples(['generate:cest', 'Unit', 'Login'], 'tests/Unit/LoginCest.php', "namespace Tests\\Unit;\n\nuse Tests\\Support\\UnitTester;\n\nfinal class LoginCest\n")]
    #[Examples(['g:cest', 'unit', 'sub/dir/loginCest.php'], 'tests/Unit/sub/dir/loginCest.php', "namespace Tests\\Unit\\sub\\dir;")]
    #[Examples(['g:cest', 'Unit', './Relative'], 'tests/Unit/RelativeCest.php', "namespace Tests\\Unit;")]
    #[Examples(['g:cest', 'Unit', 'Überweisung'], 'tests/Unit/ÜberweisungCest.php', 'class ÜberweisungCest')]
    #[Examples(['g:cest', 'Unit', 'App\Login'], 'tests/Unit/App/LoginCest.php', "namespace Tests\\Unit\\App;")]
    #[Examples(['g:test', 'Unit', 'App\User'], 'tests/Unit/App/UserTest.php', 'protected UnitTester $tester;')]
    #[Examples(['g:feature', 'Unit', 'shop/checkout'], 'tests/Unit/shop/checkout.feature', "Feature: checkout\n  In order to ...")]
    #[Examples(['g:env', 'firefox'], 'tests/_envs/firefox.yml', 'firefox')]
    #[Examples(['g:suite', 'Api'], 'tests/Api.suite.yml', 'actor: ApiTester')]
    #[Examples(['g:suite', 'Integration', 'Code'], 'tests/Support/Code.php', 'class Code extends \Codeception\Actor')]
    #[Examples(['g:helper', 'My\Helper'], 'tests/Support/Helper/My/Helper.php', "namespace Tests\\Support\\Helper\\My;")]
    #[Examples(['generate:groupobject', 'Admin'], 'tests/Support/Group/Admin.php', "public static \$group = 'admin';")]
    #[Examples(['g:group', 'Admin'], 'tests/Support/Group/Admin.php', 'extends \Codeception\GroupObject')]
    #[Examples(['g:page', 'Login'], 'tests/Support/Page/Login.php', "namespace Tests\\Support\\Page;")]
    #[Examples(['generate:pageobject', 'Acceptance', 'Login'], 'tests/Support/Page/Acceptance/Login.php', 'AcceptanceTester $I')]
    #[Examples(['g:snapshot', 'Categories'], 'tests/Support/Snapshot/Categories.php', 'extends \Codeception\Snapshot')]
    #[Examples(['g:snapshot', 'Unit', 'Categories'], 'tests/Support/Snapshot/Unit/Categories.php', 'UnitTester $I')]
    #[Examples(['g:stepobject', 'Acceptance', 'Admin', '--silent'], 'tests/Support/Step/Acceptance/Admin.php', 'class Admin extends \Tests\Support\AcceptanceTester')]
    public function createsFiles(CliTester $I, Example $example): void
    {
        [$command, $file, $content] = $example;
        $I->runCodecept(...$command);
        $I->seeSuccess();
        $I->seeInOutput($file);
        $code = $I->grabProjectFile($file);
        $I->assertStringContainsString($content, $code);
        if (str_ends_with($file, '.php')) {
            $I->assertNotEmpty(token_get_all($code, TOKEN_PARSE));
        }

        $I->runCodecept(...$command);
        $I->seeFailure();
        $I->seeInOutput('already exists');
        $I->assertSame($code, $I->grabProjectFile($file));
    }

    public function generatesCodeThatWorksTogether(CliTester $I): void
    {
        foreach ([['cest', 'Unit', 'First'], ['test', 'Unit', 'Second'], ['page', 'Unit', 'Login'], ['snapshot', 'Unit', 'Prices'], ['group', 'Slow'], ['helper', 'Unit'], ['env', 'ci']] as $command) {
            $I->runCodecept('generate:' . array_shift($command), ...$command);
            $I->seeSuccess();
        }
        $I->willType('loginAsAdmin', '');
        $I->runCodecept('g:stepobject', 'Unit', 'Admin');
        $I->assertStringContainsString("public function loginAsAdmin()", $I->grabProjectFile('tests/Support/Step/Unit/Admin.php'));

        $I->writeProjectFile('tests/Unit.suite.yml', "actor: UnitTester\nmodules:\n    enabled: [Asserts, \\Tests\\Support\\Helper\\Unit]\n");
        $I->writeProjectFile('codeception.yml', str_replace('Codeception\Extension\RunFailed', 'Tests\Support\Group\Slow', $I->grabProjectFile('codeception.yml')));
        $I->writeProjectFile('tests/Unit/AllCest.php', '<?php
            #[\Codeception\Attribute\Group("slow")]
            class AllCest {
                function injects(\Tests\Support\Step\Unit\Admin $I, \Tests\Support\Page\Unit\Login $page, \Tests\Support\Snapshot\Unit\Prices $snapshot) {
                    $I->loginAsAdmin();
                    $I->assertInstanceOf(\Codeception\Snapshot::class, $snapshot);
                }
            }');
        $I->runCodecept('run', 'Unit', '--env', 'ci');
        $I->seeSuccess();
        $I->seeInOutput('OK (3 tests, 1 assertion)');
    }

    public function rejectsBadNames(CliTester $I): void
    {
        $I->runCodecept('g:cest', 'Unit');
        $I->seeFailure();
        $I->seeInOutput('Not enough arguments (missing: "class")');
        $I->runCodecept('g:cest', 'Unknown', 'Login');
        $I->seeFailure();
        $I->seeInOutput("Suite 'Unknown' could not be found");
        $I->runCodecept('g:cest', 'Unit', 'not-a-class');
        $I->seeFailure();
        $I->seeInOutput('not-a-class');
    }

    public function extendsCommands(CliTester $I): void
    {
        $I->writeProjectFile('tests/command.php', <<<'PHP'
            <?php class Specialized extends Codeception\Command\GenerateTest implements Codeception\CustomCommandInterface {
                use Codeception\Lib\Generator\Shared\Classname;
                private array $settings = ['namespace' => 'Tests', 'support_namespace' => 'Support'];
                public static function getCommandName(): string { return 'generate:special'; }
                protected function execute(Symfony\Component\Console\Input\InputInterface $input, Symfony\Component\Console\Output\OutputInterface $output): int {
                    $output->writeln($this->supportNamespace() . $this->removeSuffix('LoginTest.php', 'Test') . $this->getNamespaceHeader('App/Login'));
                    return parent::execute($input, $output);
                }
            }
            class Template extends Codeception\Template\Bootstrap {
                protected function createSuite(string $name, string $actor, string $config): void { parent::createSuite("My$name", $actor, $config); }
                public function setup() { $this->createDirs(); $this->createUnitSuite('Tiny'); }
            }
            PHP);
        $I->writeProjectFile('codeception.yml', $I->grabProjectFile('codeception.yml') . "\nbootstrap: command.php\n");
        $I->writeProjectFile('codeception.yml', str_replace("extensions:\n", "extensions:\n    commands: [Specialized]\n", $I->grabProjectFile('codeception.yml')));
        $I->runCodecept('generate:special', 'Unit', 'Login');
        $I->seeSuccess();
        $I->seeInOutput("Tests\\Support\\Login\nnamespace App;");
        $I->grabProjectFile('tests/Unit/LoginTest.php');
        $I->willAutoload('Template', 'tests/command.php');
        $I->runCodecept('init', '\Template');
        $I->seeSuccess();
        $I->grabProjectFile('tests/MyUnit.suite.yml');
        $I->grabProjectFile('tests/Support/TinyTester.php');
    }

    public function generatesActionsForAnySignature(CliTester $I): void
    {
        $I->writeProjectFile('tests/Support/Helper/Odd.php', <<<'PHP'
            <?php
            namespace Tests\Support\Helper;
            interface Documented { /** Tells what it does. */ public function documented(); }
            class Odd extends \Codeception\Module implements Documented {
                const LIMIT = 5;
                public function documented() {}
                public function haveMany(int|string|null $a, ?self $b = null, \Countable&\Traversable ...$rest): static { return $this; }
                public function amStrict(string $text = "it's \$5\n", int $limit = self::LIMIT, array $list = ['a' => [1, null]], \RoundingMode $mode = \RoundingMode::HalfEven): never { throw new \Exception(); }
                public function seeChanged(array &$list): void { $list[] = 1; }
                #[\Deprecated('soon')] public function grabNothing(#[\SensitiveParameter] mixed $secret): null { return null; }
                /** @return iterable<string> */ public function dontSeeThings(): iterable { return []; }
            }
            PHP);
        $I->writeProjectFile('tests/Unit.suite.yml', "actor: UnitTester\nmodules: {enabled: [\\Tests\\Support\\Helper\\Odd]}\nstep_decorators: [Codeception\\Step\\ConditionalAssertion, Codeception\\Step\\TryTo, Codeception\\Step\\Retry]");
        $I->writeProjectFile('tests/Unit/OddCest.php', '<?php class OddCest { function test(Tests\Support\UnitTester $I) { $I->seeChanged([]); $I->canSeeChanged([1]); $I->tryToSeeChanged([1]); $I->haveMany(1); $I->documented(); PHPUnit\Framework\Assert::assertNull(@$I->grabNothing("x")); $I->cantSeeThings(); } }');
        $I->runCodecept('run', 'Unit');
        $I->seeSuccess();
        $I->seeInOutput('OK (1 test, 1 assertion)');
        $code = $I->grabProjectFile('tests/Support/_generated/UnitTesterActions.php');
        $texts = [
            'Tells what it does.',
            'public function haveMany(string|int|null $a, ?\Tests\Support\Helper\Odd $b = NULL, \Countable&\Traversable ...$rest): \Tests\Support\Helper\Odd',
            'int $limit = \Tests\Support\Helper\Odd::LIMIT, array $list = [\'a\' => [1, NULL]], \RoundingMode $mode = \RoundingMode::HalfEven): never',
            'public function seeChanged(array $list): void',
            "#[\\Deprecated('soon')]",
            'grabNothing(#[\SensitiveParameter()] mixed $secret): null',
            'public function canSeeChanged(', 'public function cantSeeThings(', 'public function tryToSeeChanged(array $list): bool', 'public function retrySeeChanged(',
        ];
        foreach ($texts as $text) {
            $I->assertStringContainsString($text, $code);
        }
    }

    public function showsPathsFromTheCurrentDirectory(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('app/codeception.yml', 'suites: {Unit: {actor: UnitTester}}');
        $I->runCodecept('generate:test', 'Unit', 'First', '-c', 'app');
        $I->seeInOutput('created in app/tests/Unit/FirstTest.php');
        $I->runCodecept('generate:suite', 'Api', '-c', 'app');
        $I->seeInOutput('app/tests/_support/ApiTester.php');
        $I->runCodecept('build', 'app', '-o', 'suites: Unit: actor: OtherTester');
        $I->seeInOutput('OtherTesterActions.php');
    }
}

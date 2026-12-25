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
    #[Examples(['g:cest', 'unit', 'sub/dir/loginCest.php'], 'tests/Unit/sub/dir/loginCest.php', 'namespace Tests\\Unit\\sub\\dir;')]
    #[Examples(['g:cest', 'Unit', './Relative'], 'tests/Unit/RelativeCest.php', 'namespace Tests\\Unit;')]
    #[Examples(['g:cest', 'Unit', 'Überweisung'], 'tests/Unit/ÜberweisungCest.php', 'class ÜberweisungCest')]
    #[Examples(['g:cest', 'Unit', 'App\Login'], 'tests/Unit/App/LoginCest.php', 'namespace Tests\\Unit\\App;')]
    #[Examples(['g:test', 'Unit', 'App\User'], 'tests/Unit/App/UserTest.php', "protected UnitTester \$tester;\n\n    protected function _before(): void")]
    #[Examples(['g:feature', 'Unit', 'shop/checkout'], 'tests/Unit/shop/checkout.feature', "Feature: checkout\n  In order to ...")]
    #[Examples(['g:env', 'firefox'], 'tests/_envs/firefox.yml', 'firefox')]
    #[Examples(['g:suite', 'api'], 'tests/Api.suite.yml', 'actor: ApiTester')]
    #[Examples(['g:suite', 'Integration', 'Code'], 'tests/Support/Code.php', 'class Code extends \Codeception\Actor')]
    #[Examples(['g:helper', 'My\Helper'], 'tests/Support/Helper/My/Helper.php', "declare(strict_types=1);\n\nnamespace Tests\\Support\\Helper\\My;")]
    #[Examples(['generate:groupobject', 'Admin'], 'tests/Support/Group/Admin.php', "public static \$group = 'admin';")]
    #[Examples(['g:group', 'admin'], 'tests/Support/Group/Admin.php', 'extends \Codeception\GroupObject')]
    #[Examples(['g:page', 'Login'], 'tests/Support/Page/Login.php', 'namespace Tests\\Support\\Page;')]
    #[Examples(['generate:pageobject', 'Acceptance', 'Login'], 'tests/Support/Page/Acceptance/Login.php', 'AcceptanceTester $I')]
    #[Examples(['g:page', 'unit', 'User/View'], 'tests/Support/Page/Unit/User/View.php', 'protected $unitTester;')]
    #[Examples(['g:page', 'ACCEPTANCE', 'Login'], 'tests/Support/Page/Acceptance/Login.php', 'namespace Tests\Support\Page\Acceptance;')]
    #[Examples(['g:page', 'User/View'], 'tests/Support/Page/User/View.php', 'namespace Tests\Support\Page\User;')]
    #[Examples(['g:snapshot', 'Categories'], 'tests/Support/Snapshot/Categories.php', 'extends \Codeception\Snapshot')]
    #[Examples(['g:snapshot', 'Unit', 'Categories'], 'tests/Support/Snapshot/Unit/Categories.php', 'UnitTester $I')]
    #[Examples(['g:stepobject', 'Acceptance', 'Admin', '--silent'], 'tests/Support/Step/Acceptance/Admin.php', 'class Admin extends \Tests\Support\AcceptanceTester')]
    #[Examples(['g:stepobject', 'Acceptance', 'User/Login', '--silent'], 'tests/Support/Step/Acceptance/User/Login.php', 'namespace Tests\Support\Step\Acceptance\User;')]
    #[Examples(['g:suite', 'Checks', 'Checker'], 'tests/Checks.suite.yml', "actor: Checker\n")]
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
        foreach ([['cest', 'Unit', 'First'], ['test', 'Unit', 'Second'], ['page', 'Unit', 'Login'], ['snapshot', 'Unit', 'Prices'], ['group', 'Slow'], ['helper', 'Unit'], ['env', 'ci'], ['feature', 'Unit', 'Story'], ['suite', 'Api'], ['cest', 'Api', 'Resource']] as $command) {
            $I->runCodecept('generate:' . array_shift($command), ...$command);
            $I->seeSuccess();
        }
        $I->willType('loginAsAdmin', '');
        $I->runCodecept('g:stepobject', 'Unit', 'Admin');
        $I->assertStringContainsString('public function loginAsAdmin()', $I->grabProjectFile('tests/Support/Step/Unit/Admin.php'));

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
        $I->runCodecept('run', 'Unit,Api', '--env', 'ci');
        $I->seeSuccess();
        $I->seeInOutput('OK (5 tests, 1 assertion)');
    }

    public function generatesTestsWithoutAnActor(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit.suite.yml', '');
        $I->runCodecept('g:test', 'Unit', 'User');
        $I->seeSuccess();
        $code = $I->grabProjectFile('tests/Unit/UserTest.php');
        $I->assertStringContainsString("namespace Tests\\Unit;\n\nclass UserTest extends \\Codeception\\Test\\Unit", $code);
        $I->assertStringNotContainsString('$tester', $code);
        $I->runCodecept('g:page', 'Login');
        $I->assertStringNotContainsString('__construct', $I->grabProjectFile('tests/Support/Page/Login.php'));
    }

    public function generatesCodeOfProjectsWithoutANamespace(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {actor: UnitTester}}');
        $code = static function (string $file, string ...$command) use ($I): string {
            $I->runCodecept(...$command);
            return $I->grabProjectFile("tests/$file.php");
        };
        $cest = $code('Unit/Shop/LoginCest', 'g:cest', 'Unit', 'Shop\Login');
        foreach (["namespace Unit\\Shop;\n\nuse UnitTester;\n", 'public function _before(UnitTester $I)', 'public function tryToTest(UnitTester $I)'] as $text) {
            $I->assertStringContainsString($text, $cest);
        }
        $I->assertStringContainsString("namespace Unit\\Shop;\n\nuse UnitTester;\n", $test = $code('Unit/Shop/LoginTest', 'g:test', 'Unit', 'Shop\LoginTest.php'));
        $I->assertStringContainsString('protected function _before()', $test);
        $I->assertMatchesRegularExpression('~namespace Group;.*function _before\(.*function _after\(~s', $code('_support/Group/Admin', 'g:group', 'Admin'));
        $I->assertStringContainsString("namespace Step\\Unit;\n\nclass Login extends \\UnitTester", $code('_support/Step/Unit/Login', 'g:stepobject', 'Unit', 'Login', '--silent'));
    }

    public function rejectsBadNames(CliTester $I): void
    {
        $I->runCodecept('g:cest', 'Unit', '<info>x');
        $I->seeInOutput("'<info>x' is not a valid name");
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
            <?php #[Symfony\Component\Console\Attribute\AsCommand('generate:special', 'Makes a special test', help: 'Name it well')]
            class Specialized extends Codeception\Command\GenerateTest implements Codeception\CustomCommandInterface {
                use Codeception\Lib\Generator\Shared\Classname;
                private array $settings = ['namespace' => 'Tests', 'support_namespace' => 'Support'];
                public static function getCommandName(): string { return 'generate:special'; }
                protected function configure(): void { parent::configure(); $this->addOption('kind', null, 4, suggestedValues: ['smoke']); }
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
        $I->runCodecept('help', 'generate:special');
        $I->seeInOutput('Makes a special test');
        $I->seeInOutput('Name it well');
        $I->runCodecept('_complete', '--no-interaction', '-sbash', '-c2', '-icodecept', '-igenerate:special', '-i--kind=');
        $I->seeInOutput('smoke');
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
                public function haveMany(int|string|null $a, ?self $b = NULL, \Countable&\Traversable ...$rest): static { return $this; }
                public function amStrict(string $text = "it's \$5\n", int $limit = self::LIMIT, array $list = ['a' => [1, NULL]], \RoundingMode $mode = \RoundingMode::HalfEven): never { throw new \Exception(); }
                /** Видит характер списка */ public function seeChanged(array &$list): void { $list[] = 1; }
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
            "     * Видит характер списка\n",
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

    public function noticesChangesOfInheritedActions(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {actor: UnitTester, modules: {enabled: [Helper\Pings]}}}');
        $trait = static fn(string $type) => $I->writeProjectFile('tests/_support/Helper/Ping.php', "<?php namespace Helper; trait Ping { public function ping($type \$value) { echo '[pinged]'; } }");
        $I->writeProjectFile('tests/_support/Helper/Pings.php', '<?php namespace Helper; class Pings extends \Codeception\Module { use Ping; }');
        $I->writeProjectFile('tests/Unit/PingCest.php', '<?php class PingCest { function a(UnitTester $I) { $I->ping("text"); } }');
        $trait('int');
        $I->runCodecept('run');
        $I->seeInOutput('must be of type int');
        $trait('string');
        $I->runCodecept('run');
        $I->seeInOutput('[pinged]');
        $I->seeSuccess();
    }

    public function rebuildsActorsWhenModulesChange(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {actor: UnitTester}}');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { function a(UnitTester $I) { $I->assertTrue(true); } }');
        $I->runCodecept('build');
        $I->runCodecept('run', '-o', 'suites: Unit: modules: enabled: [Asserts]');
        $I->seeInOutput('OK (1 test, 1 assertion)');
    }

    public function tellsThatActorsCannotBeWritten(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {actor: UnitTester}}');
        $I->writeProjectFile('tests/_support/_generated', 'not a directory');
        $I->runCodecept('build');
        $I->seeFailure();
        $I->seeInOutput("UnitTesterActions.php can't be written");
    }

    public function asksAgainAfterAnInvalidAction(CliTester $I): void
    {
        $I->willType('open', '2x', 'close', '');
        $I->runCodecept('generate:stepobject', 'Unit', 'Door');
        $I->seeInOutput("'2x' is not a valid name");
        $code = $I->grabProjectFile('tests/Support/Step/Unit/Door.php');
        $I->assertStringContainsString('function open(): void', $code);
        $I->assertStringContainsString('function close(): void', $code);
    }

    public function rejectsNamesOfSuites(CliTester $I): void
    {
        $I->amInAProject('suites: {}');
        $I->runCodecept('g:suite', 'invalid-dash-suite');
        $I->seeFailure();
        $I->seeInOutput('contains invalid characters');
    }

    public function createsTheDirectoryOfASuite(CliTester $I): void
    {
        $I->amInAProject('suites: {}');
        $I->runCodecept('g:suite', 'Api');
        $I->grabProjectFile('tests/Api/.gitkeep');
    }

    public function generatesAttributesOfActions(CliTester $I): void
    {
        $I->writeProjectFile('tests/Support/Helper/Odd.php', <<<'PHP2'
            <?php
            namespace Tests\Support\Helper;
            class Odd extends \Codeception\Module {
                #[\Acme\Tag('magic', 'dark')] #[\Acme\Other] public function seeMarked(#[\Acme\Old('it\'s old'), \Acme\Values([1, 2])] $value) {}
            }
            PHP2);
        $I->writeProjectFile('tests/Unit.suite.yml', "actor: UnitTester\nmodules: {enabled: [\\Tests\\Support\\Helper\\Odd]}\nstep_decorators: [Codeception\\Step\\ConditionalAssertion]");
        $I->runCodecept('build');
        $code = $I->grabProjectFile('tests/Support/_generated/UnitTesterActions.php');
        $I->assertMatchesRegularExpression('~^<\?php .*\n// phpcs:ignoreFile\n~', $code);
        foreach (['seeMarked', 'canSeeMarked'] as $method) {
            $I->assertStringContainsString("*/\n    #[\\Acme\\Tag('magic', 'dark')]\n    #[\\Acme\\Other()]\n    public function $method(#[\\Acme\\Old('it\\'s old')]#[\\Acme\\Values([1, 2])] \$value) {", $code);
        }
    }

    public function writesTestsNextToTheOnesOfTheSuite(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {path: ., actor: UnitTester}}');
        $I->runCodecept('g:cest', 'Unit', 'Some');
        $I->runCodecept('g:test', 'Unit', 'Some');
        $I->grabProjectFile('tests/SomeTest.php');
        $I->grabProjectFile('tests/SomeCest.php');
        $I->runCodecept('run');
        $I->seeInOutput('OK (2 tests');
    }

    public function generatesNoCestWithoutAnActor(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->runCodecept('g:cest', 'Unit', 'Some');
        $I->seeFailure();
        $I->seeInOutput('Suite Unit has no actor');
    }

    public function createsEnvironmentsInTheProject(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('app/codeception.yml', '');
        $I->runCodecept('g:env', 'ci', '-c', 'app');
        $I->grabProjectFile('app/tests/_envs/ci.yml');
    }

    public function buildsNothingWithoutAnActor(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->runCodecept('build');
        $I->seeSuccess();
        $I->assertSame([], [...$I->grabProjectFiles('tests/_support/*.php'), ...$I->grabProjectFiles('tests/_support/*/*.php')]);
    }

    public function writesStrictClasses(CliTester $I): void
    {
        $I->runCodecept('g:page', 'Acceptance', 'Login');
        $I->assertStringContainsString('$this->acceptanceTester = $I;', $I->grabProjectFile('tests/Support/Page/Acceptance/Login.php'));
        $I->assertStringContainsString('declare(strict_types=1);', $I->grabProjectFile('tests/Support/UnitTester.php'));
    }

    public function buildsActorsUnlessToldNotTo(CliTester $I): void
    {
        $file = 'tests/Support/_generated/UnitTesterActions.php';
        $code = $I->grabProjectFile($file);
        $I->writeProjectFile($file, strtok($code, "\n") . "\n");
        $I->runCodecept('build');
        $I->assertSame($code, $I->grabProjectFile($file));
        $I->writeProjectFile('tests/Unit.suite.yml', 'actor: UnitTester');
        $I->writeProjectFile('tests/Unit/PlainCest.php', '<?php class PlainCest { function a() {} }');
        $I->runCodecept('run', 'Unit', 'PlainCest', '--no-rebuild');
        $I->seeSuccess();
        $I->assertSame($code, $I->grabProjectFile($file));
        $I->runCodecept('run', 'Unit', 'PlainCest');
        $I->assertNotSame($code, $I->grabProjectFile($file));
        $I->runCodecept('clean');
        $I->dontSeeProjectFile($file);
    }

    public function refusesWhatPhpCannotRead(CliTester $I): void
    {
        foreach ([['g:page', 'List'], ['g:helper', 'Class'], ['g:suite', 'Zoo', 'static']] as $command) {
            $I->runCodecept(...$command);
            $I->seeFailure();
            $I->seeInOutput("as it's a keyword of PHP");
        }
        $I->writeProjectFile('tests/Unit/Blocked', '');
        $I->runCodecept('g:cest', 'Unit', 'Blocked\Foo');
        $I->seeFailure();
        $I->seeInOutput("File tests/Unit/Blocked/FooCest.php can't be written");
        $I->dontSeeInOutput('Warning');
    }

    public function asksForActionsOnlyIfTheyCanBeWritten(CliTester $I): void
    {
        foreach (['Nope' => "Suite 'Nope' could not be found", 'Unit' => 'already exists'] as $suite => $message) {
            $I->runCodecept('g:stepobject', 'Unit', 'Login', '--silent');
            $I->willType('signIn', '');
            $I->runCodecept('g:stepobject', $suite, 'Login');
            $I->seeFailure();
            $I->seeInOutput($message);
            $I->dontSeeInOutput('Add action');
        }
    }
}

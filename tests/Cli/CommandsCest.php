<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Tests\Support\CliTester;
use Tests\Support\Helper\Codecept;

final class CommandsCest
{
    public function listsCommands(CliTester $I): void
    {
        $I->runCodecept();
        $I->seeSuccess();
        $I->seeInOutput('generate:pageobject');
        $I->seeInOutput('Executes tests.');
    }

    public function explainsACommand(CliTester $I): void
    {
        $I->runCodecept('g:suite', '--help');
        $I->seeSuccess();
        $I->seeInOutput('Creates new test suite. Requires suite name, actor name is optional.');
        $I->seeInOutput('generate:suite [options] [--] <suite> [<actor>]');
    }

    public function runsCustomCommands(CliTester $I): void
    {
        $I->writeProjectFile('tests/Support/Greet.php', '<?php
            namespace Support;
            use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
            use Symfony\Component\Console\Output\OutputInterface;
            class Greet extends \Symfony\Component\Console\Command\Command implements \Codeception\CustomCommandInterface {
                public static function getCommandName(): string { return "app:greet"; }
                protected function configure(): void { $this->addArgument("who", InputArgument::REQUIRED)->addOption("loud", null, InputOption::VALUE_NONE); }
                protected function execute(InputInterface $input, OutputInterface $output): int {
                    $output->writeln(($input->getOption("loud") ? "HELLO " : "hello ") . $input->getArgument("who"));
                    return 3;
                }
            }');
        $I->writeProjectFile('codeception.yml', $I->grabProjectFile('codeception.yml') . "extensions:\n    commands: [Support\\Greet]\n");
        $I->runCodecept('app:greet', 'you', '--loud');
        $I->seeExitCode(3);
        $I->seeInOutput('HELLO you');
    }

    public function runsCustomTemplates(CliTester $I): void
    {
        $I->writeProjectFile('template.php', '<?php
            namespace Codeception\Template;
            class Shop extends \Codeception\InitTemplate {
                public function setup() {
                    $name = $this->ask("Name?", "shop");
                    $kind = $this->ask("Kind?", ["small", "big"]);
                    $this->ask("Sure?", false) || $this->say("Not sure");
                    $this->createEmptyDirectory("$name/tests");
                    $this->gitIgnore("$name/output");
                    $this->createHelper("Cart", "$name/support", ["namespace" => "Shop"]);
                    $this->createActor("Buyer", "$name/support", ["actor" => "Buyer", "modules" => ["enabled" => ["Asserts", "\\Shop\\Support\\Helper\\Cart"]]]);
                    $this->say("Added " . $this->addModulesToComposer(["Asserts", "\\Shop\\Support\\Helper\\Cart"]));
                    $this->saySuccess("Created a $kind $name");
                }
            }');
        $I->willAutoload('Codeception\Template\Shop', 'template.php');
        $I->willType('books', 'huge', 'big', 'n');
        $I->runCodecept('init', 'Shop');
        $I->seeSuccess();
        $I->seeInOutput('Not sure');
        $I->seeInOutput('Added 0');
        $I->seeInOutput('Created a big books');
        $I->grabProjectFile('books/tests/.gitkeep');
        $I->assertStringContainsString('class Cart extends \Codeception\Module', $I->grabProjectFile('books/support/Helper/Cart.php'));
        $I->assertStringContainsString('function assertSame(', $I->grabProjectFile('books/support/_generated/BuyerActions.php'));
    }

    public function leavesProjectsToTheirOwnVersion(CliTester $I): void
    {
        $I->writeProjectFile('vendor/codeception/codeception/app.php', '<?php echo "local version";');
        $I->runCodecept('--version');
        $I->seeInOutput('local version');
        $I->runCodecept('--version', '--no-redirect');
        $I->seeSuccess();
        $I->dontSeeInOutput('local version');
        $I->seeInOutput('Codeception ' . \Codeception\Codecept::VERSION);
    }

    public function installsModulesOfTemplates(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('composer.json', '{"config": {"vendor-dir": "packages"}}');
        $I->writeProjectFile('packages/composer/autoload_classmap.php', '<?php return [];');
        $I->writeProjectFile('packages/composer/autoload_psr4.php', '<?php return [];');
        $I->haveProgram('composer', 'echo "composer got: ", implode(" ", array_slice($argv, 1));');
        $I->willType('', '', '');
        $I->runCodecept('init', 'Api');
        $I->seeSuccess();
        $I->seeInOutput('composer got: require --dev codeception/module-rest');
        $I->haveProgram('composer', 'exit(1);');
        $I->writeProjectFile('other/composer.json', '{}');
        $I->willType('', '', '');
        $I->runCodecept('init', 'Api', '--path', 'other');
        $I->seeSuccess();
        $I->seeInOutput("Composer couldn't install the modules");
        $I->seeInOutput(' as 5.4.0"');
        $I->runCodecept('init', 'Api', '--path', 'another', '-n');
        $I->seeInOutput(' as 5.4.0"');
    }

    public function listsInstalledModules(CliTester $I): void
    {
        $I->runCodecept('--version');
        $I->seeSuccess();
        $I->assertMatchesRegularExpression('~Installed modules:\n(?:  .*\n)*  codeception/module-asserts +\S+$~m', $I->grabOutput());
        $I->dontSeeInOutput('codeception/lib-');
        $I->runCodecept('list');
        $I->dontSeeInOutput('Installed modules:');
    }

    #[Examples('--config', 'app/codeception.yml')]
    #[Examples('--config=app/codeception.yml')]
    #[Examples('-c', 'app/codeception.yml')]
    #[Examples('-capp/codeception.yml')]
    #[Examples('-vcapp/codeception.yml')]
    public function findsCustomCommandsOfAnotherProject(CliTester $I, Example $example): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('app/tests/commands.php', '<?php class Thing extends Symfony\Component\Console\Command\Command implements Codeception\CustomCommandInterface { static function getCommandName(): string { return "generate:thing"; } function configure(): void { $this->addOption("loud"); } function execute($input, $output): int { $output->writeln($input->getOption("loud") ? "HELLO" : "hello"); return 0; } }');
        $I->writeProjectFile('app/codeception.yml', "bootstrap: commands.php\nextensions: {commands: [Thing]}");
        $I->runCodecept(...$example);
        $I->seeSuccess();
        $I->seeInOutput('generate:thing');
        $I->runCodecept(...['generate:thing', ...$example, '--loud']);
        $I->seeInOutput('HELLO');
        $I->runCodecept('-c', 'missing/codeception.yml');
        $I->seeFailure();
        $I->seeInOutput('`missing/codeception.yml` could not be found');
    }

    public function usesTheAutoloaderOfTheInstalledVersion(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('vendor/codeception/codeception/app.php', '<?php echo $GLOBALS["_composer_autoload_path"];');
        $I->willPrepend('<?php $GLOBALS["_composer_autoload_path"] = "/global/vendor/autoload.php";');
        $I->runCodecept('list');
        $I->seeInOutput('/project-');
        $I->seeInOutput('/vendor/autoload.php');
        $I->dontSeeInOutput('/global/');
    }

    public function showsErrorsAndTheUsageOfCommands(CliTester $I): void
    {
        $I->runCodecept('g:cest', 'Unit');
        $I->seeFailure();
        $I->seeInOutput('Not enough arguments (missing: "class").');
        $I->seeInOutput('generate:cest [-o|--override OVERRIDE] [--] <suite> <class>');
        $I->dontSeeInOutput('Exception');
        $I->runCodecept('g:cest', 'Nope', 'A', '-q');
        $I->seeFailure();
        $I->seeInOutput("Suite 'Nope' could not be found");
        $I->runCodecept('selfupdate', '--help');
        $I->seeSuccess();
        $I->seeInOutput('self-update');
        $I->runCodecept('help', 'run');
        $I->dontSeeInOutput('Full reference');
        $I->dontSeeInOutput('[default: false]');
    }

    public function tellsWhereAnErrorComesFrom(CliTester $I): void
    {
        $I->amInAProject("bootstrap: ../classes.php\nextensions: {enabled: [Shop]}\nsuites: {Unit: {}}");
        $I->writeTest('ATest', 'function testA() ' . Codecept::PASS);
        $I->writeProjectFile('classes.php', "<?php class Shop extends Codeception\Extension {\n function _initialize(): void { \$this->open(); } }");
        $I->runCodecept('run');
        $I->seeFailure();
        $I->seeInOutput("[Error] Call to undefined method Shop::open()\nin ");
        $I->seeInOutput('classes.php:2');
        $I->writeProjectFile('classes.php', '<?php throw new RuntimeException("closed");');
        $I->runCodecept('build', '-q');
        $I->seeInOutput("[RuntimeException] closed\nin ");
        $I->writeProjectFile('classes.php', '<?php throw new Codeception\Exception\ConfigurationException("closed");');
        $I->runCodecept('run');
        $I->seeInOutput('closed');
        $I->dontSeeInOutput('classes.php');
    }

    public function letsOtherCommandsPrintDuringASilentRun(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {}}');
        $I->writeTest('ATest', 'function testA() { $this->assertSame(["0", "0"], [getenv("SHELL_VERBOSITY"), (string) $_SERVER["SHELL_VERBOSITY"]]); }');
        $I->runCodecept('run', '--silent');
        $I->seeSuccess();
    }

    public function explainsWhatACommandHasToBe(CliTester $I): void
    {
        $I->amInAProject("bootstrap: classes.php\nextensions: {commands: [Plain]}");
        $I->writeProjectFile('tests/classes.php', '<?php class Plain extends Symfony\Component\Console\Command\Command {}');
        $I->runCodecept('list');
        $I->seeFailure();
        $I->seeInOutput('Command Plain must implement the interface Codeception\CustomCommandInterface');
        $I->writeProjectFile('tests/classes.php', '<?php class Plain implements Codeception\CustomCommandInterface { static function getCommandName(): string { return "plain"; } }');
        $I->runCodecept('list');
        $I->seeFailure();
        $I->seeInOutput('Command Plain must extend Symfony\Component\Console\Command\Command');
    }
}

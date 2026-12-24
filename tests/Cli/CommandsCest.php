<?php

declare(strict_types=1);

namespace Tests\Cli;

use Tests\Support\CliTester;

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
        $I->seeFailure();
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
        $I->haveProgram('composer', 'echo "composer got: $*"');
        $I->willType('', '', '');
        $I->runCodecept('init', 'Api');
        $I->seeSuccess();
        $I->seeInOutput('composer got: require --dev codeception/module-rest');
        $I->haveProgram('composer', 'exit 1');
        $I->writeProjectFile('other/composer.json', '{}');
        $I->willType('', '', '');
        $I->runCodecept('init', 'Api', '--path', 'other');
        $I->seeSuccess();
        $I->seeInOutput("Composer couldn't install the modules");
        $I->seeInOutput(' as 5.4.0"');
    }
}

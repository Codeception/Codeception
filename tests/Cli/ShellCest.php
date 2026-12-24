<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Tests\Support\CliTester;

final class ShellCest
{
    public function triesActionsInTheConsole(CliTester $I): void
    {
        $I->willType('$I->seeTitle("Home")', '$sum = 40 + 2', '$I->seeTitle("Other")', 'function twice($x) {', 'return 2 * $x;', '}', 'echo "still ", twice($sum);', 'exit', 'echo "too late"');
        $I->runCodecept('console', 'Steps');
        $I->seeSuccess();
        $I->seeInOutput('Interactive console of suite Steps');
        $I->seeInOutput('Failed asserting that two strings are identical');
        $I->seeInOutput('still 84');
        $I->dontSeeInOutput('too late');
        $I->assertStringContainsString('seeTitle("Other")', $I->grabProjectFile('tests/_output/.pause.log'));
    }

    #[Examples('Cest', 'class PauseCest { private $x = 42; function test(Support\UnitTester $I) { $I->pause(["y" => 5]); } }', '$I::class')]
    #[Examples('Cest', 'class PauseCest { private $x = 42; function test() { codecept_pause(["y" => 5]); } }', '"Support\UnitTester"')]
    #[Examples('Test', 'class PauseTest extends Codeception\Test\Unit { private $x = 42; function testIt() { $this->pause(["y" => 5]); } }', '$this->tester::class')]
    public function pausesTests(CliTester $I, Example $example): void
    {
        [$format, $code, $actor] = $example;
        $I->writeProjectFile("tests/Unit/Pause$format.php", "<?php $code");
        $I->willType('echo "x is $this->x, y is $y, ", ' . $actor . ';', 'exit');
        $I->runCodecept('run', 'Unit', "Pause$format", '--debug');
        $I->seeSuccess();
        $I->seeInOutput('Execution PAUSED');
        $I->seeInOutput('x is 42, y is 5, Support\UnitTester');

        $I->runCodecept('run', 'Unit', "Pause$format");
        $I->seeSuccess();
        $I->dontSeeInOutput('PAUSED');
    }

    #[Examples(2)]
    #[Examples(15)]
    public function cleansUpAndReportsWhenItIsInterrupted(CliTester $I, Example $example): void
    {
        $I->writeProjectFile('tests/Unit/SlowCest.php', '<?php class SlowCest {
            function _after() { touch(codecept_output_dir("cleaned")); }
            function sleeps() { touch(codecept_output_dir("started")); sleep(20); }
            function zNever() { touch(codecept_output_dir("never")); } }');
        $start = microtime(true);
        $I->interruptCodecept($example[0], 'tests/_output/started', 'run', 'Unit', 'SlowCest', '--xml');
        $I->assertLessThan(10, microtime(true) - $start);
        $I->seeFailure();
        $I->seeInOutput('TESTS EXECUTION TERMINATED');
        $I->seeInOutput('Tests: 1, Assertions: 0, Errors: 1.');
        $I->grabProjectFile('tests/_output/cleaned');
        $I->dontSeeProjectFile('tests/_output/never');
        $I->assertStringContainsString('sleeps', $I->grabProjectFile('tests/_output/report.xml'));
    }

    public function keepsTheResultWhenTestsAreStillBeingLoaded(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/SlowCest.php', '<?php touch(codecept_output_dir("started")); sleep(20); class SlowCest {}');
        $I->interruptCodecept(15, 'tests/_output/started', 'run', 'Unit');
        $I->seeFailure();
        $I->seeInOutput('TESTS EXECUTION TERMINATED');
        $I->dontSeeInOutput("Couldn't parse");
    }

    public function completesCommandsAndSuites(CliTester $I): void
    {
        $I->runCodecept('completion', 'bash');
        preg_match('~-a[\d.]+~', $I->grabOutput(), $version);
        $complete = static fn(string ...$words) => ['_complete', '--no-interaction', '-sbash', ...$version, '-c' . count($words), ...array_map(static fn($word) => "-i$word", $words)];
        $I->runCodecept(...$complete('codecept', 'run'));
        $I->seeSuccess();
        $I->seeInOutput("Features\nSteps\nUnit\nWeb");
        $I->runCodecept('_complete', '--no-interaction', '-sbash', ...$version, ...['-c2', '-icodecept', '-irun', '-i--con']);
        $I->seeInOutput('--config');
        $I->runCodecept(...$complete('codecept'));
        $I->seeInOutput('generate:cest');
        $I->runCodecept('_completion', '--generate-hook', '--shell-type', 'bash');
        $I->seeSuccess();
        $I->seeInOutput('complete -F _sf_codecept codecept');
    }

    public function registersCustomCommands(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $command = '<?php class %1$s extends Symfony\Component\Console\Command\Command implements Codeception\CustomCommandInterface {
            use Codeception\Command\Shared\ConfigTrait;
            public static function getCommandName(): string { return "%2$s"; }
            protected function configure(): void { $this->addOption("config", "c", Symfony\Component\Console\Input\InputOption::VALUE_OPTIONAL, "Use custom path for config"); }
            protected function execute(Symfony\Component\Console\Input\InputInterface $input, Symfony\Component\Console\Output\OutputInterface $output): int { $output->writeln("%1$s: " . $this->overrideConfig(["settings: shuffle: true"])["settings"]["shuffle"]); return 3; }
        } ';
        $I->writeProjectFile('tests/commands.php', sprintf($command, 'Thing', 'generate:thing') . '?>' . sprintf($command, 'Dry', 'dry-run'));
        $I->writeProjectFile('codeception.yml', "bootstrap: commands.php\nextensions: {commands: [Thing, Dry]}");
        $I->runCodecept('generate:thing');
        $I->seeInOutput('Thing: 1');
        $I->runCodecept('dry-run', '-c', 'codeception.yml');
        $I->seeInOutput('Dry: 1');
        $I->runCodecept('list');
        $I->seeInOutput('generate:thing');

        $I->writeProjectFile('codeception.yml', 'extensions: {commands: [Missing]}');
        $I->runCodecept('my:thing');
        $I->seeFailure();
        $I->seeInOutput('Command class Missing not found');
    }

    public function leavesTheConsoleWhenItIsInterrupted(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/PauseCest.php', '<?php class PauseCest { function _after() { touch("cleaned"); } function test() { codecept_pause(); } }');
        $I->willType('touch("started"); sleep(20);', 'touch("late");', 'exit');
        $I->interruptCodecept(15, 'started', 'run', 'Unit', 'PauseCest', '--debug');
        $I->seeFailure();
        $I->seeInOutput('Tests: 1, Assertions: 0, Errors: 1.');
        $I->grabProjectFile('cleaned');
        $I->dontSeeProjectFile('late');
    }

    public function ignoresTheConfigurationOfPsysh(CliTester $I): void
    {
        $I->writeProjectFile('.psysh.php', '<?php return ["usePcntl" => true];');
        $I->writeProjectFile('tests/Unit/PauseCest.php', '<?php class PauseCest { function test() { codecept_pause(); echo getenv("CHANGE"); } }');
        $I->willType('putenv("CHANGE=it " . "lasts");', 'exit');
        $I->runCodecept('run', 'Unit', 'PauseCest', '--debug');
        $I->seeInOutput('it lasts');
        $I->dontSeeInOutput('Trust');
    }
}

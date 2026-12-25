<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Command as Commands;
use Codeception\Exception\ConfigurationException;
use Codeception\Internal\Helpers;
use Codeception\Lib\Console\Output;
use Composer\InstalledVersions;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\CompleteCommand;
use Symfony\Component\Console\Command\DumpCompletionCommand;
use Symfony\Component\Console\Command\HelpCommand;
use Symfony\Component\Console\Command\ListCommand;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\HelperSet;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Application extends \Symfony\Component\Console\Application
{
    /** @var array<string, class-string<Command>> by name, aliases follow a pipe and a leading one hides the command */
    private const array COMMANDS = [
        'bootstrap' => Commands\Bootstrap::class,
        'build' => Commands\Build::class,
        'clean' => Commands\Clean::class,
        'config:validate' => Commands\ConfigValidate::class,
        'console' => Commands\Console::class,
        'dry-run' => Commands\DryRun::class,
        'generate:cest' => Commands\GenerateCest::class,
        'generate:environment' => Commands\GenerateEnvironment::class,
        'generate:feature' => Commands\GenerateFeature::class,
        'generate:groupobject' => Commands\GenerateGroup::class,
        'generate:helper' => Commands\GenerateHelper::class,
        'generate:pageobject' => Commands\GeneratePageObject::class,
        'generate:scenarios' => Commands\GenerateScenarios::class,
        'generate:snapshot' => Commands\GenerateSnapshot::class,
        'generate:stepobject' => Commands\GenerateStepObject::class,
        'generate:suite' => Commands\GenerateSuite::class,
        'generate:test' => Commands\GenerateTest::class,
        'gherkin:snippets' => Commands\GherkinSnippets::class,
        'gherkin:steps' => Commands\GherkinSteps::class,
        'init' => Commands\Init::class,
        'run' => Commands\Run::class,
        'self-update|selfupdate' => Commands\SelfUpdate::class,
        '|_completion' => Commands\CompletionFallback::class,
    ];

    /** The working directory at the start, which bootstrap files may change. */
    public static string $directory = '';

    private bool $isLoading = false;

    public function __construct()
    {
        parent::__construct('Codeception', Codecept::VERSION);
        $this->setCatchErrors();
        $factories = [
            'help' => static fn() => new HelpCommand(),
            'list' => static fn() => new ListCommand(),
            '_complete' => static fn() => new CompleteCommand(),
            'completion' => static fn() => new DumpCompletionCommand(),
        ];
        foreach (self::COMMANDS as $names => $class) {
            foreach (array_filter(explode('|', $names)) as $name) {
                $factories[$name] = static fn() => new $class($names);
            }
        }
        $this->setCommandLoader(new FactoryCommandLoader($factories));
    }

    protected function getDefaultCommands(): array
    {
        return [];
    }

    protected function getDefaultHelperSet(): HelperSet
    {
        return new Helpers();
    }

    protected function doRunCommand(Command $command, InputInterface $input, OutputInterface $output): int
    {
        $helpers = $command->getHelperSet();
        $helpers instanceof Helpers && $helpers->skipDefaultsOnce();
        return parent::doRunCommand($command, $input, $output);
    }

    /** Must run before bootstrap files, which may bring another version of symfony/console. */
    public static function loadConsole(): void
    {
        array_map(class_exists(...), [HelpCommand::class, ListCommand::class, CompleteCommand::class, DumpCompletionCommand::class, ...Helpers::DEFAULTS]);
    }

    public function registerCustomCommands(?string $config = null): void
    {
        $config = Configuration::config($config);
        $classes = $config['extensions']['commands'];
        foreach ($classes as $class) {
            class_exists($class) || throw new ConfigurationException("Extension: Command class $class not found");
            is_subclass_of($class, CustomCommandInterface::class) || throw new ConfigurationException("Extension: Command $class must implement the interface " . CustomCommandInterface::class);
            $command = new $class($class::getCommandName());
            $command instanceof Command || is_callable($command) || throw new ConfigurationException("Extension: Command $class must extend " . Command::class);
            $this->addCommand($command);
        }
    }

    public function run(?InputInterface $input = null, ?OutputInterface $output = null): int
    {
        self::$directory = (string) getcwd();
        return parent::run($input, $output ?? new Output());
    }

    public function doRun(InputInterface $input, OutputInterface $output): int
    {
        if ($input->hasParameterOption(['--version', '-V'], true)) {
            $output->writeln($this->getLongVersion() . "\n\nInstalled modules:");
            foreach (array_filter(InstalledVersions::getInstalledPackages(), static fn(string $name) => str_starts_with($name, 'codeception/module-')) as $package) {
                $output->writeln(sprintf('  %-34s %s', $package, InstalledVersions::getPrettyVersion($package)));
            }
            return Command::SUCCESS;
        }
        if (!in_array($this->getCommandName($input), ['bootstrap', 'init'], true) && !$this->loadCustomCommands($input, $output)) {
            return Command::FAILURE;
        }
        return parent::doRun($input, $output);
    }

    private function loadCustomCommands(InputInterface $input, OutputInterface $output): bool
    {
        $config = $this->getCommandName($input) === '_complete' ? null : $input->getParameterOption(['--config', '-c'], null, true) ?? $input->getOption('config');
        $this->isLoading = true;
        register_shutdown_function(function () use ($output): void {
            if ($this->isLoading) {
                $output->writeln('<error>The bootstrap file has ended the process.</error>');
                exit(125);
            }
        });
        \Phar::running() !== '' && self::loadConsole();
        try {
            ($config !== null || Configuration::exists()) && $this->registerCustomCommands($config);
            return true;
        } catch (ConfigurationException $e) {
            $output->writeln('<error>' . OutputFormatter::escape($e->getMessage()) . '</error>', Output::VERBOSITY_QUIET);
            return false;
        } finally {
            $this->isLoading = false;
        }
    }

    protected function getCommandName(InputInterface $input): ?string
    {
        try {
            $input->bind($this->getDefinition());
        } catch (ExceptionInterface) {
        }
        return parent::getCommandName($input);
    }

    protected function getDefaultInputDefinition(): InputDefinition
    {
        $flag = InputOption::VALUE_NONE;
        return new InputDefinition([
            new InputArgument('command', InputArgument::REQUIRED, 'The command to execute'),
            new InputOption('config', 'c', InputOption::VALUE_OPTIONAL, 'Use custom path for config'),
            new InputOption('help', 'h', $flag, 'Display help for the given command'),
            new InputOption('silent', '', $flag, 'Only output suites and results (run), skip questions (generate:stepobject), output nothing (other commands)'),
            new InputOption('quiet', 'q', $flag, 'Only display errors'),
            new InputOption('verbose', 'v|vv|vvv', $flag, 'Increase the verbosity of messages: v for normal output, vv for steps and debug, vvv for debug'),
            new InputOption('version', 'V', $flag, 'Display this application version'),
            new InputOption('colors', '', $flag, 'Use colors in output'),
            new InputOption('no-colors', '', $flag, 'Force no colors in output'),
            new InputOption('ansi', '', $flag, 'Force ANSI output'),
            new InputOption('no-ansi', '', $flag, 'Disable ANSI output and characters outside of ASCII'),
            new InputOption('no-interaction', 'n', $flag, 'Do not ask any interactive question'),
        ]);
    }

    protected function configureIO(InputInterface $input, OutputInterface $output): void
    {
        parent::configureIO($input, $output);
        $has = static fn(string $option) => $input->hasParameterOption($option, true);
        $has('--colors') && $output->setDecorated(true);
        $has('--no-colors') && $output->setDecorated(false);
        if ($output instanceof Output) {
            $output->ascii = $has('--no-ansi');
        }
        if ($has('--silent')) {
            $isOwn = in_array($this->getCommandName($input), ['run', 'generate:stepobject', 'g:stepobject'], true);
            $output->setVerbosity($isOwn ? Output::VERBOSITY_NORMAL : Output::VERBOSITY_QUIET);
            if ($isOwn) { // commands that tests start would be silent as well
                $_ENV['SHELL_VERBOSITY'] = $_SERVER['SHELL_VERBOSITY'] = 0;
                putenv('SHELL_VERBOSITY=0');
            }
        }
    }

    protected function doRenderThrowable(\Throwable $e, OutputInterface $output): void
    {
        do {
            $isExpected = $e instanceof ConfigurationException || $e instanceof ExceptionInterface;
            $title = $output->isVerbose() || !$isExpected ? '[' . $e::class . '] ' : '';
            $output->writeln("\n<error>$title" . OutputFormatter::escape($e->getMessage()) . '</error>', Output::VERBOSITY_QUIET);
            if (!$output->isVerbose() && !$isExpected && ($e instanceof \Error || !str_starts_with($e->getFile(), __DIR__))) {
                $output->writeln(OutputFormatter::escape("in {$e->getFile()}:{$e->getLine()}"), Output::VERBOSITY_QUIET);
            }
            if ($output->isVerbose()) {
                $output->writeln("\nException trace:");
                foreach ([['file' => $e->getFile(), 'line' => $e->getLine()], ...$e->getTrace()] as $frame) {
                    isset($frame['file'], $frame['line']) && $output->writeln("  $frame[file]:$frame[line]");
                }
            }
        } while ($output->isVerbose() && $e = $e->getPrevious());
    }

    public function renderThrowable(\Throwable $e, OutputInterface $output): void
    {
        $e instanceof ExceptionInterface ? parent::renderThrowable($e, $output) : $this->doRenderThrowable($e, $output);
    }
}

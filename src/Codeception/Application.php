<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Command as Commands;
use Codeception\Exception\ConfigurationException;
use Codeception\Lib\Console\Output;
use Composer\InstalledVersions;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Application extends \Symfony\Component\Console\Application
{
    /** @var array<string, class-string<Command>> */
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
        'self-update' => Commands\SelfUpdate::class,
        '_completion' => Commands\CompletionFallback::class,
    ];

    /** The one that Codeception was started in, as bootstrap files may change it. */
    public static string $directory = '';

    public function __construct()
    {
        parent::__construct('Codeception', Codecept::VERSION);
        method_exists($this, 'setCatchErrors') && $this->setCatchErrors();
        $this->setCommandLoader(new FactoryCommandLoader(array_map(
            static fn(string $name) => static fn() => new (self::COMMANDS[$name])($name),
            array_combine(array_keys(self::COMMANDS), array_keys(self::COMMANDS)),
        )));
    }

    public function registerCustomCommands(?string $config = null): void
    {
        $config = Configuration::config($config);
        $classes = $config['extensions']['commands'];
        foreach ($classes as $class) {
            class_exists($class) || throw new ConfigurationException("Extension: Command class $class not found");
            is_subclass_of($class, CustomCommandInterface::class) || throw new ConfigurationException("Extension: Command $class must implement the interface " . CustomCommandInterface::class);
            $command = new $class($class::getCommandName());
            method_exists($this, 'addCommand') ? $this->addCommand($command) : $this->add($command);
        }
    }

    public function run(?InputInterface $input = null, ?OutputInterface $output = null): int
    {
        self::$directory = (string) getcwd();
        if (($_SERVER['argv'][1] ?? '') === '_complete') {
            $items = [...$this->getDefinition()->getArguments(), ...$this->getDefinition()->getOptions()];
            $this->setDefinition(new InputDefinition(array_filter($items, static fn($item) => $item->getName() !== 'config')));
        }
        $output ??= new Output();
        try {
            return parent::run($input, $output);
        } catch (\Error $e) {
            if (method_exists($this, 'setCatchErrors')) { // otherwise it's symfony/console 5.4, which only catches exceptions
                throw $e;
            }
            $this->renderThrowable($e, $output);
            return $this->isAutoExitEnabled() ? exit(Command::FAILURE) : Command::FAILURE;
        }
    }

    public function doRun(InputInterface $input, OutputInterface $output): int
    {
        if ($input->hasParameterOption(['--version', '-V'], true)) {
            $output->writeln($this->getLongVersion() . "\n\nInstalled modules:");
            foreach (preg_grep('~^codeception/(?:module|lib)-~', InstalledVersions::getInstalledPackages()) as $package) {
                $output->writeln(sprintf('  %-34s %s', $package, InstalledVersions::getPrettyVersion($package)));
            }
            return Command::SUCCESS;
        }
        if (!in_array($this->getCommandName($input), ['bootstrap', 'init'], true)) {
            $config = $this->getCommandName($input) === '_complete' ? null : $input->getParameterOption(['--config', '-c'], null, true);
            $isLoaded = false;
            register_shutdown_function(static function () use (&$isLoaded, $output): void {
                if (!$isLoaded) {
                    $output->writeln('<error>The bootstrap file has ended the process.</error>');
                    exit(125);
                }
            });
            $this->has('list'); // loads our symfony/console before the bootstrap file can bring another version
            try {
                ($config !== null || Configuration::exists()) && $this->registerCustomCommands($config);
            } catch (ConfigurationException $e) {
                $output->writeln('<error>' . OutputFormatter::escape($e->getMessage()) . '</error>');
                return Command::FAILURE;
            } finally {
                $isLoaded = true;
            }
        }
        return parent::doRun($input, $output);
    }

    protected function getCommandName(InputInterface $input): ?string
    {
        try {
            $input->bind($this->getDefinition());
        } catch (\Symfony\Component\Console\Exception\ExceptionInterface) {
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
            new InputOption('silent', '', $flag, 'Do not output any message'),
            new InputOption('quiet', 'q', $flag, 'Do not output any message'),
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
        $has = static fn(string ...$options) => $input->hasParameterOption($options, true);
        $has('--colors', '--ansi') && $output->setDecorated(true);
        $has('--no-colors', '--no-ansi') && $output->setDecorated(false);
        if ($output instanceof Output) {
            $output->ascii = $has('--no-ansi');
        }
        $has('--no-interaction', '-n') && $input->setInteractive(false);
        $output->setVerbosity(match (true) {
            $has('--quiet', '-q'), $has('--silent') && !in_array($this->getCommandName($input), ['run', 'generate:stepobject', 'g:stepobject'], true) => Output::VERBOSITY_QUIET,
            $has('-vvv') => Output::VERBOSITY_DEBUG,
            $has('-vv') => Output::VERBOSITY_VERY_VERBOSE,
            $has('-v', '--verbose') => Output::VERBOSITY_VERBOSE,
            default => $output->getVerbosity(),
        });
    }

    protected function doRenderThrowable(\Throwable $e, OutputInterface $output): void
    {
        do {
            $title = $output->isVerbose() || !$e instanceof ConfigurationException ? '[' . $e::class . '] ' : '';
            $output->writeln("\n<error>$title" . OutputFormatter::escape($e->getMessage()) . '</error>');
            if ($output->isVerbose()) {
                $output->writeln("\nException trace:");
                foreach ([['file' => $e->getFile(), 'line' => $e->getLine()], ...$e->getTrace()] as $frame) {
                    isset($frame['file']) && $output->writeln("  $frame[file]:$frame[line]");
                }
            }
        } while ($output->isVerbose() && $e = $e->getPrevious());
    }

    public function renderThrowable(\Throwable $e, OutputInterface $output): void
    {
        $this->doRenderThrowable($e, $output);
    }
}

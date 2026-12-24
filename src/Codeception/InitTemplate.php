<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Command\Shared\FileSystemTrait;
use Codeception\Command\Shared\StyleTrait;
use Codeception\Exception\ConfigurationException;
use Codeception\Internal\ActorGenerator;
use Codeception\Internal\Files;
use Codeception\Lib\ModuleContainer;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * Codeception templates allow creating a customized setup and configuration for your project.
 * An abstract class for installation template. Each init template should extend it and implement a `setup` method.
 * Use it to build a custom setup class which can be started with `codecept init` command.
 *
 *
 * ```php
 * <?php
 * namespace Codeception\Template; // it is important to use this namespace so codecept init could locate this template
 * class CustomInstall extends \Codeception\InitTemplate
 * {
 *      public function setup()
 *      {
 *         // implement this
 *      }
 * }
 * ```
 * This class provides various helper methods for building customized setup
 */
abstract class InitTemplate
{
    use FileSystemTrait;
    use StyleTrait;

    public const string GIT_IGNORE = '.gitignore';

    protected string $namespace = 'Tests';

    protected string $supportNamespace = 'Support';

    protected string $actorSuffix = 'Tester';

    protected string $workDir = '.';

    public function __construct(protected InputInterface $input, protected OutputInterface $output)
    {
        $this->addStyles($output);
        if ($input->hasOption('namespace') && $input->getOption('namespace') !== null) {
            $this->namespace = trim($input->getOption('namespace'), '\\');
        }
    }

    /**
     * Change the directory where Codeception should be installed.
     */
    public function initDir(string $workDir): void
    {
        $this->checkInstalled($workDir);
        $this->sayInfo("Initializing Codeception in $workDir");
        $this->createDirectoryFor($workDir);
        chdir($workDir);
        $this->workDir = $workDir;
    }

    /**
     * Override this method to create customized setup.
     *
     * @return mixed
     */
    abstract public function setup();

    /**
     * ```php
     * <?php
     * // propose firefox as default browser
     * $this->ask('select the browser of your choice', 'firefox');
     *
     * // propose firefox or chrome possible options
     * $this->ask('select the browser of your choice', ['firefox', 'chrome']);
     *
     * // ask true/false question
     * $this->ask('do you want to proceed (y/n)', true);
     * ```
     *
     * @return mixed|string
     */
    protected function ask(string $question, array|string|bool|null $answer = null): mixed
    {
        $question = "? $question";
        $prompt = match (true) {
            is_array($answer) => new ChoiceQuestion("$question <info>($answer[0])</info> ", $answer, 0),
            is_bool($answer) => new ConfirmationQuestion("$question <info>(" . ($answer ? 'Y/n' : 'y/N') . ')</info> ', $answer),
            default => new Question($question . ($answer === null ? ' ' : " <info>($answer)</info> "), $answer),
        };
        return new QuestionHelper()->ask($this->input, $this->output, $prompt);
    }

    /**
     * Print a message to console.
     *
     * ```php
     * <?php
     * $this->say('Welcome to Setup');
     * ```
     */
    protected function say(string $message = ''): void
    {
        $this->output->writeln($message);
    }

    /**
     * Print a successful message
     */
    protected function saySuccess(string $message): void
    {
        $this->say("<success> $message </success>");
    }

    /**
     * Print error message
     */
    protected function sayError(string $message): void
    {
        $this->say("<error> $message </error>");
    }

    /**
     * Print warning message
     */
    protected function sayWarning(string $message): void
    {
        $this->say("<warning> $message </warning>");
    }

    /**
     * Print info message
     */
    protected function sayInfo(string $message): void
    {
        $this->say("<info>$message</info>");
    }

    /**
     * Create a helper class inside a directory
     */
    protected function createHelper(string $name, string $directory, array $settings = []): void
    {
        $namespace = implode('\\', array_filter([
            trim($settings['namespace'] ?? $this->namespace, '\\'),
            trim($settings['support_namespace'] ?? (isset($settings['namespace']) ? '' : $this->supportNamespace), '\\'),
            'Helper',
        ]));
        $file = "$directory/Helper/$name.php";
        $this->createFile($file, "<?php\n\ndeclare(strict_types=1);\n\nnamespace $namespace;\n\n// Public methods declared in a helper are available as actions of the actor\n\nclass $name extends \\Codeception\\Module\n{\n}\n");
        require_once $file;
        $this->sayInfo("$name helper has been created in $directory/Helper");
    }

    /**
     * Create an empty directory and add a placeholder file into it
     */
    protected function createEmptyDirectory(string $dir): void
    {
        $this->createFile("$dir/.gitkeep", '');
    }

    protected function gitIgnore(string $path): void
    {
        $this->createFile("$path/" . self::GIT_IGNORE, "*\n!" . self::GIT_IGNORE . "\n");
    }

    protected function checkInstalled(string $dir = '.'): void
    {
        if (is_file("$dir/codeception.yml") || is_file("$dir/codeception.dist.yml")) {
            throw new ConfigurationException("Codeception is already installed in $dir");
        }
    }

    /**
     * Create an Actor class and generate actions for it.
     *
     * Requires a suite config as array in 3rd parameter.
     *
     * @param array<string,mixed> $suiteConfig
     */
    protected function createActor(string $name, string $directory, array $suiteConfig): void
    {
        $settings = $suiteConfig + ['name' => $name, 'path' => $directory, 'namespace' => $this->namespace, 'modules' => []];
        $settings['actor'] = ltrim(ActorGenerator::supportNamespace($settings) . "\\$name", '\\');
        $manager = new SuiteManager(new EventDispatcher(), $name, $settings);
        try {
            $manager->createModules();
        } catch (ConfigurationException $e) {
            $this->say("<notice>{$e->getMessage()}</notice>");
        }
        $generator = new ActorGenerator($settings, $manager->getModuleContainer());
        $this->createFile("$directory/{$generator->actionsFile()}", $generator->actionsCode(), true);
        if ($this->createFile("$directory/$name.php", $generator->actorCode())) {
            $this->say("<info>Created</info> $directory/$name.php");
        }
    }

    protected function addModulesToComposer(array $modules): ?int
    {
        $packages = array_filter(ModuleContainer::$packages, static fn(string $module) => in_array($module, $modules, true) && !class_exists("Codeception\\Module\\$module"), ARRAY_FILTER_USE_KEY);
        if (!$packages) {
            return 0;
        }
        $command = 'composer require --dev ' . implode(' ', $packages);
        $hint = "\nReleases that only accept Codeception 5 need an alias first:\n\n  composer require --dev \"codeception/codeception:" . Codecept::VERSION . ' as 5.4.0"';
        if (!is_file('composer.json') || !$this->input->isInteractive() || !$this->ask("Some modules aren't installed yet. Run `$command`?", true)) {
            $this->say("\nThe suites use modules that aren't installed yet, add them with:\n\n  $command\n$hint");
            return null;
        }
        passthru($command, $exitCode);
        if ($exitCode !== 0) {
            $this->sayWarning("Composer couldn't install the modules");
            $this->say($hint);
            return null;
        }
        $composer = json_decode(Files::read('composer.json'), true);
        $this->updateComposerClassMap($composer['config']['vendor-dir'] ?? 'vendor');
        return count($packages);
    }

    private function updateComposerClassMap(string $vendorDir = 'vendor'): void
    {
        $loader = \Composer\Autoload\ClassLoader::getRegisteredLoaders()[realpath($vendorDir) ?: $vendorDir] ?? null;
        if ($loader) {
            $loader->addClassMap(require "$vendorDir/composer/autoload_classmap.php");
            foreach (require "$vendorDir/composer/autoload_psr4.php" as $prefix => $directories) {
                $loader->setPsr4($prefix, $directories);
            }
        }
    }
}

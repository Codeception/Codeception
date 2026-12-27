<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Codecept;
use Codeception\Internal\Command;
use Codeception\Internal\Options;
use Codeception\Internal\PhpUnit;
use Codeception\Internal\Runner;
use Codeception\Lib\Console\Output;
use Codeception\Util\Debug;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Executes tests.
 *
 * Usage:
 *
 * * `codecept run Acceptance`: run all acceptance tests
 * * `codecept run tests/Acceptance/MyCest.php`: run only MyCest
 * * `codecept run Acceptance MyCest`: same as above
 * * `codecept run Acceptance MyCest:myTestInIt`: run one test from a Cest
 * * `codecept run Acceptance MyCest:myTestInIt#1`: run one example or data provider item by number
 * * `codecept run Acceptance MyCest:myTestInIt#1-3`: run a range of examples or data provider items
 * * `codecept run Acceptance MyCest:myTestInIt@name.*`: run data provider items with matching names
 * * `codecept run Acceptance checkout.feature`: run feature-file
 * * `codecept run Acceptance -g slow`: run tests from *slow* group
 * * `codecept run Unit,Functional`: run only unit and functional suites
 *
 * Verbosity modes:
 *
 * * `codecept run -v`: print enabled modules of each suite and more detailed results
 * * `codecept run --steps`: print step-by-step execution
 * * `codecept run -vv`: print steps and debug information
 * * `codecept run --debug`: alias for `-vv`
 * * `codecept run -vvv`: print Codeception-internal debug information
 *
 * Load config:
 *
 * * `codecept run -c path/to/another/config`: from another dir
 * * `codecept run -c another_config.yml`: from another config file
 *
 * Override config values:
 *
 * * `codecept run -o "settings: shuffle: true"`: enable shuffle
 * * `codecept run -o "modules: config: Db: dsn: 'mysql:host=localhost;dbname=test'"`: change module config
 *
 * Overridden values take precedence over suite and environment config.
 *
 * Run with specific extension
 *
 * * `codecept run --ext Recorder` run with Recorder extension enabled
 * * `codecept run --ext DotReporter` run with DotReporter printer
 * * `codecept run --ext "My\Custom\Extension"` run with an extension loaded by class name
 *
 * Re-run tests that failed or had errors (according to `_output/failed`)
 *
 * * `codecept run -g failed`
 *
 * Full reference:
 * ```
 * Arguments:
 *  suite                 suite to be tested
 *  test                  test to be run
 *
 * Options:
 *  -o, --override=OVERRIDE Override config values (multiple values allowed)
 *  --config (-c)          Use custom path for config
 *  --report               Show output in compact style
 *  --html                 Generate html with results (default: "report.html")
 *  --xml                  Generate JUnit XML Log (default: "report.xml")
 *  --phpunit-xml          Generate PhpUnit XML Log (default: "phpunit-report.xml")
 *  --no-redirect          Do not redirect to Composer-installed version in vendor/codeception
 *  --colors               Use colors in output
 *  --no-colors            Force no colors in output (useful to override config file)
 *  --silent               Only outputs suite names and final results. Almost the same as `--quiet`
 *  --steps                Show steps in output
 *  --debug (-d)           Alias for `-vv`
 *  --bootstrap            Execute bootstrap script before the test
 *  --coverage             Run with code coverage (default: "coverage.serialized")
 *  --disable-coverage-php Don't generate CodeCoverage report in raw PHP serialized format
 *  --coverage-html        Generate CodeCoverage HTML report in path (default: "coverage")
 *  --coverage-xml         Generate CodeCoverage XML report in file (default: "coverage.xml")
 *  --coverage-text        Generate CodeCoverage text report in file (default: "coverage.txt")
 *  --coverage-phpunit     Generate CodeCoverage PHPUnit report in file (default: "coverage-phpunit")
 *  --coverage-cobertura   Generate CodeCoverage Cobertura report in file (default: "cobertura.xml")
 *  --coverage-crap4j      Generate CodeCoverage report in Crap4J XML format (default: "crap4j.xml")
 *  --no-exit              Don't finish with exit code
 *  --group (-g)           Groups of tests to be executed (multiple values allowed)
 *  --skip (-s)            Skip selected suites (multiple values allowed)
 *  --skip-group (-x)      Skip selected groups (multiple values allowed)
 *  --env                  Run tests in selected environments. (multiple values allowed, environments can be merged with ',')
 *  --fail-fast (-f)       Stop after nth failure (defaults to 1)
 *  --no-rebuild           Do not rebuild actor classes on start
 *  --ext (-e)             Run with extension enabled (multiple values allowed)
 *  --shard                Execute subset of tests to run tests on different machines, e.g. 1/3, 2/3, 3/3
 *  --filter               Filter tests by name
 *  --grep                 Filter tests by name (alias to --filter)
 *  --no-artifacts         Don't report about artifacts
 *  --help (-h)            Display this help message.
 *  --quiet (-q)           Do not output any message. Almost the same as `--silent`
 *  --verbose (-v|vv|vvv)  Increase the verbosity of messages: `v` for normal output, `vv` for steps and debug, `vvv` for Codeception-internal debug
 *  --version (-V)         Display this application version.
 *  --ansi                 Force ANSI output.
 *  --no-ansi              Disable ANSI output.
 *  --no-interaction (-n)  Do not ask any interactive question.
 *  --seed                 Use the given seed for shuffling tests
 * ```
 *
 */
class Run extends Command
{
    protected const array ARGUMENTS = ['suite' => self::OPTIONAL, 'test' => self::OPTIONAL];

    protected const array OPTIONS = self::OVERRIDE + [
        'report' => ['r', self::FLAG, 'Show output in compact style'],
        'html' => ['', self::OPTIONAL_VALUE, 'Generate html with results (default: report.html)'],
        'xml' => ['', self::OPTIONAL_VALUE, 'Generate JUnit XML Log (default: report.xml)'],
        'phpunit-xml' => ['', self::OPTIONAL_VALUE, 'Generate PhpUnit XML Log (default: phpunit-report.xml)'],
        'steps' => ['', self::FLAG, 'Show steps in output'],
        'debug' => ['d', self::FLAG, 'Show debug and scenario output'],
        'bootstrap' => ['', self::OPTIONAL_VALUE, 'Execute custom PHP script before running tests. Path can be absolute or relative to current working directory'],
        'no-redirect' => ['', self::FLAG, 'Use this version even if the project has its own in vendor'],
        'coverage' => ['', self::OPTIONAL_VALUE, 'Run with code coverage (default: coverage.serialized)'],
        'disable-coverage-php' => ['', self::FLAG, "Don't generate CodeCoverage report in raw PHP serialized format"],
        'coverage-html' => ['', self::OPTIONAL_VALUE, 'Generate CodeCoverage HTML report in path (default: coverage)'],
        'coverage-xml' => ['', self::OPTIONAL_VALUE, 'Generate CodeCoverage XML report in file (default: coverage.xml)'],
        'coverage-text' => ['', self::OPTIONAL_VALUE, 'Generate CodeCoverage text report in file (default: coverage.txt)'],
        'coverage-crap4j' => ['', self::OPTIONAL_VALUE, 'Generate CodeCoverage report in Crap4J XML format (default: crap4j.xml)'],
        'coverage-cobertura' => ['', self::OPTIONAL_VALUE, 'Generate CodeCoverage report in Cobertura XML format (default: cobertura.xml)'],
        'coverage-phpunit' => ['', self::OPTIONAL_VALUE, 'Generate CodeCoverage PHPUnit report in file (default: coverage-phpunit)'],
        'no-exit' => ['', self::FLAG, "Don't finish with exit code"],
        'group' => ['g', self::VALUES, 'Groups of tests to be executed'],
        'skip' => ['s', self::VALUES, 'Skip selected suites'],
        'skip-group' => ['x', self::VALUES, 'Skip selected groups'],
        'env' => ['', self::VALUES, 'Run tests in selected environments'],
        'fail-fast' => ['f', self::OPTIONAL_VALUE, 'Stop after nth failure'],
        'no-rebuild' => ['', self::FLAG, 'Do not rebuild actor classes on start'],
        'seed' => ['', self::VALUE, 'Define random seed for shuffle setting'],
        'shard' => ['', self::VALUE, 'Execute subset of tests to run tests on different machine. To split tests on 3 machines to run with shards: 1/3, 2/3, 3/3'],
        'filter' => ['', self::VALUE, 'Filter tests by name'],
        'grep' => ['', self::VALUE, 'Filter tests by name (alias to --filter)'],
        'no-artifacts' => ['', self::FLAG, "Don't report about artifacts"],
        'ext' => ['e', self::VALUES, 'Run with extension enabled'],
    ];

    private const array SETTINGS = [
        'report' => 'report',
        'steps' => 'steps',
        'groups' => 'group',
        'excludeGroups' => 'skip-group',
        'env' => 'env',
        'fail-fast' => 'fail-fast',
        'no-rebuild' => 'no-rebuild',
        'shard' => 'shard',
        'no-artifacts' => 'no-artifacts',
    ];

    private bool $isRunning = false;

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output = $output instanceof Output ? $output : new Output();
        $input->getOption('debug') && $output->setVerbosity(max($output->getVerbosity(), Output::VERBOSITY_VERY_VERBOSE));
        $output->isDebugging() && Debug::setOutput($output);
        $output->writeln('Codeception PHP Testing Framework v' . Codecept::VERSION . ' on PHP ' . PHP_VERSION . (PhpUnit::isInstalled() ? ' with PHPUnit ' . PhpUnit::version() : ' without PHPUnit'));

        $suites = explode(',', (string) $input->getArgument('suite'));
        if (array_filter($suites, static fn(string $name) => str_starts_with($name, '*::')) && preg_grep('~^[^*]+::~', $suites)) {
            $output->writeln('<error>Wildcard options can not be combined with specific suites of included apps.</error>');
            return self::INVALID;
        }

        $config = $this->loadConfig($input);
        $this->applySettings($config['settings'], $input);
        if (($config['settings']['debug'] ?? false) && !$output->isQuiet() && !$output->isDebugging() && !$input->getOption('silent')) {
            $output->setVerbosity(Output::VERBOSITY_VERY_VERBOSE);
            Debug::setOutput($output);
        }
        if (!$input->hasParameterOption(['--colors', '--ansi', '--no-colors', '--no-ansi'], true)) {
            $output->setDecorated($config['settings']['colors'] && (string) getenv('NO_COLOR') === '');
        }
        $options = Options::fromInput($input);

        $this->isRunning = true;
        $process = getmypid();
        register_shutdown_function(function () use ($output, $process): void {
            if ($this->isRunning && getmypid() === $process) {
                $output->writeln("\n\n<error>COMMAND DID NOT FINISH PROPERLY.</error>", Output::VERBOSITY_QUIET);
                $error = error_get_last();
                $error && $error['type'] & (E_ERROR | E_CORE_ERROR | E_COMPILE_ERROR) && $output->line("$error[message]\nin $error[file]:$error[line]");
                // other shutdown functions may exit with another code, so this has to be done after them
                static $last;
                $last = new class {
                    public function __destruct()
                    {
                        exit(125);
                    }
                };
            }
        });
        try {
            $result = new Runner($options, $output)->run();
        } finally {
            $this->isRunning = false;
        }
        return $result->wasSuccessful() || $input->getOption('no-exit') ? self::SUCCESS : self::FAILURE;
    }

    private function applySettings(array $settings, InputInterface $input): void
    {
        $names = self::SETTINGS + ($input->getArgument('suite') === null && $input->getOption('grep') === null ? ['filter' => 'filter'] : []);
        foreach (array_intersect_key($names, array_filter($settings)) as $setting => $name) {
            $option = $this->getDefinition()->getOption($name);
            $input->getOption($name) === $option->getDefault() && $input->setOption($name, match (true) {
                $option->isArray() => array_map(strval(...), array_values((array) $settings[$setting])),
                $option->acceptValue() => (string) $settings[$setting],
                default => true,
            });
        }
    }
}

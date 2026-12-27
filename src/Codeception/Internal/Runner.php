<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Application;
use Codeception\Configuration;
use Codeception\Event\PrintResultEvent;
use Codeception\Event\SuiteEvent;
use Codeception\Events;
use Codeception\Exception\ConfigurationException;
use Codeception\Internal\Config\Projects;
use Codeception\Lib\Console\Output;
use Codeception\Lib\GroupManager;
use Codeception\Lib\Interfaces\ConsolePrinter;
use Codeception\Lib\Notification;
use Codeception\Reporter\HtmlReporter;
use Codeception\Reporter\ReportPrinter;
use Codeception\ResultAggregator;
use Codeception\Subscriber\ErrorHandler;
use Codeception\SuiteManager;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class Runner
{
    private const string ENOUGH_MEMORY = '1024M';

    private readonly ResultAggregator $result;

    private ?Coverage $coverage = null;

    private ?HtmlReporter $html = null;

    /** @var array<string, Report\JUnitReport> */
    private array $junit = [];

    private readonly EventDispatcher $dispatcher;

    /** @var array<class-string, object> */
    private array $extensions = [];

    /** @var array<string, mixed>|null */
    private ?array $extensionOptions = null;

    private readonly Report\ConsoleReport $report;

    public function __construct(private readonly Options $options, private readonly Output $output)
    {
        $this->report = new Report\ConsoleReport($output, $options);
        $this->result = new ResultAggregator($options->failFast);
        $this->dispatcher = new EventDispatcher();
        PhpUnit::prepare();
    }

    public static function limitMemory(int|string|null $limit): void
    {
        $current = ini_parse_quantity((string) ini_get('memory_limit'));
        $limit ??= $current >= 0 && $current < ini_parse_quantity(self::ENOUGH_MEMORY) ? self::ENOUGH_MEMORY : null;
        $limit === null || ini_set('memory_limit', (string) $limit);
    }

    public function run(): ResultAggregator
    {
        if ($this->options->bootstrap) {
            Application::loadConsole();
            require_once realpath($this->options->bootstrap) ?: throw new ConfigurationException("Bootstrap file {$this->options->bootstrap} can't be loaded");
        }
        $config = Configuration::config();
        self::limitMemory($config['settings']['memory_limit']);
        if (isset($config['reporters'])) {
            Notification::warning("'reporters' option is not supported! Custom reporters must be reimplemented as extensions.", '');
        }
        $outputDir = $this->options->reports ? Configuration::outputDir() : '';
        $this->prepareReports($outputDir, (bool) $config['settings']['strict_xml']);
        $this->extensions = $this->loadExtensions(['enabled' => [...$config['extensions']['enabled'], ...$this->options->extensions]] + $config['extensions']);
        if ($this->options->compact) {
            $this->dispatcher->addSubscriber(new ReportPrinter([], $this->output));
            $this->report->isReplaced = true;
        }
        $problem = null;
        Terminated::throwOnSignals($this->result->stop(...));
        try {
            $this->runTarget($this->options->target);
        } catch (\Throwable $problem) {
            if (!$problem instanceof Terminated && $this->result->testCount() === 0) {
                throw $problem;
            }
        }
        $problem ??= Terminated::$last;
        $hasResult = !$problem || $problem instanceof Terminated || !$this->result->wasSuccessful();
        $hasResult && $this->report->finish($this->result);
        $errorHandler = new ErrorHandler();
        $errorHandler->handle($event = new SuiteEvent(settings: $config['settings']));
        $defects = $this->result->defects();
        try {
            $unwritten = $this->writeReports($outputDir);
            $problem ??= $unwritten;
            $hasResult && $this->dispatcher->hasListeners(Events::RESULT_PRINT_AFTER) && $this->dispatcher->dispatch(new PrintResultEvent($this->result), Events::RESULT_PRINT_AFTER);
        } finally {
            $errorHandler->onFinish($event);
        }
        // listeners may have added failures
        $this->result->defects() === $defects || $this->report->finish($this->result);
        $problem && throw $problem;
        return $this->result;
    }

    private function runTarget(string $target): void
    {
        [$path, $filter] = self::splitFilter($target);
        $file = self::locate((string) $path);
        $isProject = preg_match('~^[^:]*::~', $target) && !(preg_match('~[./\\\\]~', (string) $path) && is_file((string) $file));
        $names = array_filter(explode(',', $isProject ? $target : (string) $path), static fn(string $name) => $name !== '');
        $areSuites = $isProject || $target === '' || ($file === null && count($names) > 1) || self::findSuite((string) $path) !== null;
        ($areSuites && ($isProject || $filter === null)) || $this->options->test === '' || throw new ConfigurationException("'{$this->options->test}' can only be given after the name of a suite, not after $target");
        $areSuites ? $this->runSuites($names, $isProject ? null : $filter) : $this->runPath($path, $filter);
    }

    private function prepareReports(string $outputDir, bool $isStrict): void
    {
        if (array_any(array_keys($this->options->reports), static fn(string $type) => str_starts_with($type, 'coverage'))) {
            $this->coverage = Coverage::create($this->options->reports, $this->output);
        }
        if (isset($this->options->reports['html'])) {
            $this->html = new HtmlReporter(['html' => self::absolute($this->options->reports['html'], $outputDir)], $this->output);
            $this->dispatcher->addSubscriber($this->html);
        }
        foreach (array_intersect(['xml', 'phpunit-xml'], array_keys($this->options->reports)) as $type) {
            $this->junit[$type] = new Report\JUnitReport($this->output, $isStrict, $type === 'phpunit-xml');
        }
    }

    private function writeReports(string $outputDir): ?\Throwable
    {
        $files = array_map(static fn(string $file) => self::absolute($file, $outputDir), array_filter($this->options->reports));
        $steps = [
            fn() => $this->options->reports && Configuration::outputDir(), // a test may have deleted it
            fn() => $this->coverage?->print($this->output),
        ];
        foreach (array_intersect_key($files, $this->junit) as $type => $file) {
            $steps[] = fn() => $this->junit[$type]->write(self::inDirectory($file));
        }
        $steps[] = fn() => $this->html && self::inDirectory($files['html']) && $this->html->afterResult(new PrintResultEvent($this->result));
        $steps[] = fn() => $this->coverage?->report($outputDir, $this->output);
        $problem = null;
        foreach ($steps as $step) {
            try {
                $step();
            } catch (\Throwable $e) {
                $problem ??= $e;
            }
        }
        return $problem;
    }

    private static function inDirectory(string $file): string
    {
        is_dir(dirname($file)) || @mkdir(dirname($file), 0o777, true);
        return $file;
    }

    private static function absolute(string $file, string $directory): string
    {
        return codecept_is_path_absolute($file) ? $file : $directory . $file;
    }

    /** @param string[] $names */
    private function runSuites(array $names, ?string $filter = null): void
    {
        $foreign = array_map(static fn(string $name) => explode('::', $name, 2), array_filter($names, static fn(string $name) => str_contains($name, '::')));
        $own = array_diff_key($names, $foreign);
        [$path, $filter] = $filter === null ? self::splitFilter($this->options->test) : [null, $filter];
        if ($path !== null && preg_grep('~^\*::~', $names)) {
            throw new ConfigurationException("Path '$path' can't be used together with suites of all projects");
        }
        $executed = 0;
        $missing = $foreign;
        $root = Configuration::projectDir();
        foreach (self::projects() as $include => $config) {
            if ($include === null) {
                $executed += $this->runProject($own ? array_map(self::suiteNamed(...), $own) : ($foreign ? [] : Configuration::suites()), $path, $filter);
                if ($own && !$foreign) {
                    break;
                }
                continue;
            }
            $name = trim(strtr(substr($include, strlen($root)), '\\', '/'), '/');
            $wanted = array_filter($foreign, static fn(array $pair) => in_array($pair[0], ['*', $name, $config['namespace']], true));
            $found = array_filter(array_map(static fn(array $pair) => self::findSuite($pair[1]), $wanted));
            $missing = array_diff_key($missing, $found);
            $suites = $foreign ? array_values(array_unique($found)) : Configuration::suites();
            if ($suites || ((!$foreign || $wanted) && !is_dir(Configuration::testsDir()) && !$config['include'])) {
                $this->output->line("\n[" . ($config['namespace'] ?: $name) . "]: tests from $include", 'bold');
                $executed += $this->runProject($suites, $path, $filter);
            }
        }
        $missing && throw new ConfigurationException("Suite '" . implode("', '", array_map(static fn(array $pair) => implode('::', $pair), $missing)) . "' could not be found");
        $executed || throw new ConfigurationException($names ? "Suite '" . implode("', '", $names) . "' is skipped" : 'There are no suites to run');
    }

    /** @return iterable<string|null, array> the project that is run and the ones it includes, which know its groups */
    private static function projects(): iterable
    {
        $groups = Configuration::includes() ? new GroupManager(Configuration::config()['groups'])->toArray() : [];
        return Projects::load($groups ? ['groups' => $groups] : []);
    }

    private function runPath(?string $path, ?string $filter): void
    {
        $given = $path === null
            ? Configuration::testsDir()
            : self::locate($path) ?? throw new ConfigurationException(preg_match('~[/\\\\.]~', $path) ? "File or path not found: $path" : "Suite '$path' could not be found");
        $full = (string) realpath($given);
        $executed = 0;
        $isEverything = $full === realpath(Configuration::testsDir());
        foreach (self::projects() as $include => $config) {
            if ($isEverything || str_starts_with(Files::unify(realpath(Configuration::testsDir()) ?: Configuration::testsDir()), Files::unify($full))) {
                $include === null || $this->output->line("\n[" . ($config['namespace'] ?: basename($include)) . "]: tests from $include", 'bold');
                $executed += $this->runProject(Configuration::suites(), null, $filter);
                continue;
            }
            if (!$executed && $suite = self::suiteOf($given, $config)) {
                $this->runProject([$suite], Files::normalize($given), $filter) || throw new ConfigurationException("Suite '$suite' is skipped");
                return;
            }
        }
        $executed || throw new ConfigurationException("$path doesn't belong to any suite");
    }

    private static function locate(string $path): ?string
    {
        $directories = ['', Configuration::projectDir(), Configuration::testsDir()];
        $files = array_merge(...array_map(static fn(string $directory) => [$directory . $path, "$directory$path.php"], $directories));
        return $path === '' ? null : array_find([...$files, strtr($path, '\\', '/')], static fn(string $file) => file_exists($file));
    }

    public static function suiteOf(string $path, array $config): ?string
    {
        $paths = [Files::unify(Files::normalize($path)), Files::unify((string) realpath($path))];
        $lengths = [];
        foreach (Configuration::suites() as $suite) {
            $directory = Configuration::suiteSettings($suite, $config)['path'];
            foreach (array_filter([$directory, (string) realpath($directory)]) as $candidate) {
                if (array_any($paths, static fn(string $path) => str_starts_with($path, Files::unify($candidate)))) {
                    $lengths[$suite] = strlen($candidate);
                }
            }
        }
        arsort($lengths);
        return $lengths ? (string) array_key_first($lengths) : null;
    }

    /** @return array{string|null, string|null} */
    private static function splitFilter(string $test): array
    {
        $drive = preg_match('~^\w:[/\\\\]~', $test) ? 2 : 0;
        $length = $drive + strcspn($test, ':', $drive);
        return [$length ? substr($test, 0, $length) : null, $length < strlen($test) ? substr($test, $length + 1) : null];
    }

    public static function findSuite(string $name): ?string
    {
        $known = Configuration::suites();
        return in_array($name, $known, true) ? $name : array_find($known, static fn(string $suite) => strcasecmp($suite, $name) === 0);
    }

    public static function suiteNamed(string $name): string
    {
        return self::findSuite($name) ?? throw new ConfigurationException("Suite '$name' could not be found");
    }

    /** @param string[] $suites */
    private function runProject(array $suites, ?string $path = null, ?string $filter = null): int
    {
        $config = Configuration::config();
        is_dir(Configuration::testsDir()) || $config['include'] || throw new ConfigurationException('Directory ' . Configuration::testsDir() . ' of the tests does not exist');
        $options = $this->options->withFilter($filter);
        $suites = array_udiff($suites, $this->options->skipSuites, strcasecmp(...));
        foreach ($suites as $suite) {
            foreach ($this->environmentsOf($suite) as $environment) {
                $this->result->shouldStop() || $this->runSuite($suite, $environment, $path, $options);
            }
        }
        return count($suites);
    }

    /** @return list<string|null> */
    private function environmentsOf(string $suite): array
    {
        $known = $this->options->environments ? Configuration::suiteSettings($suite, Configuration::config())['env'] : [];
        return $known
            ? array_values(array_filter(array_unique($this->options->environments), static fn(string $env) => !array_diff_key(array_flip(explode(',', $env)), $known)))
            : [null];
    }

    private function runSuite(string $name, ?string $environment, ?string $path, Options $options): void
    {
        $settings = Configuration::suiteSettings($name, Configuration::config(), $environment);
        $isReplaced = $this->report->isReplaced;
        $extensions = $this->loadExtensions($settings['extensions'], array_keys($this->extensions));
        $manager = new SuiteManager($this->dispatcher, $name, $settings, $options);
        try {
            $this->runManager($manager, $settings, $path, $options);
        } finally {
            array_map($this->dispatcher->removeSubscriber(...), [...array_values($extensions), $manager->hooks, $this->report]);
            $this->report->isReplaced = $isReplaced;
        }
        unset($manager, $extensions);
        gc_collect_cycles();
    }

    private function runManager(SuiteManager $manager, array $settings, ?string $path, Options $options): void
    {
        $manager->initialize();
        $manager->loadTests($path);
        $this->report->startSuite($manager->getSuite());
        if ($manager->getSuite()->getTestCount()) {
            $manager->isShuffled() && $this->output->line("[Seed] $options->seed");
            $options->shard && $this->output->line('[Shard ' . implode('/', $options->shard) . ']');
            $this->coverage?->startSuite($settings, $manager->getModuleContainer()->all());
            $this->report->listenTo($this->dispatcher);
            try {
                $manager->run($this->result, function (Outcome $outcome): void {
                    $this->report->printOutcome($outcome);
                    array_walk($this->junit, static fn(Report\JUnitReport $report) => $report->add($outcome));
                }, $this->coverage);
            } finally {
                $this->coverage?->endSuite();
            }
        }
        $this->report->endSuite();
    }

    private function loadExtensions(array $config, array $except = []): array
    {
        // extensions may silence the console, but not each other
        $this->extensionOptions ??= $this->options->toArray(['verbosity' => $this->output->getVerbosity(), 'colors' => $this->output->isDecorated()] + Configuration::config()['settings']);
        $extensions = Extensions::load($config, $this->dispatcher, $this->extensionOptions, $except);
        $this->report->isReplaced = $this->report->isReplaced
            || (Configuration::config()['settings']['silent'] ?? false)
            || array_any($extensions, static fn(object $extension) => $extension instanceof ConsolePrinter);
        return $extensions;
    }
}

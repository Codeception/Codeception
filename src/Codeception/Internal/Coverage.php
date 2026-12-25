<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Configuration;
use Codeception\Coverage\Filter;
use Codeception\Coverage\PhpCodeCoverageFactory;
use Codeception\Exception\ConfigurationException;
use Codeception\Lib\Console\Output;
use Codeception\Lib\Interfaces\Remote;
use Codeception\Lib\Notification;
use Codeception\Test\Descriptor;
use Codeception\Test\Test;
use PHPUnit\Runner\Version as PhpUnitVersion;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Exception as CodeCoverageException;
use SebastianBergmann\CodeCoverage\Report;
use SebastianBergmann\CodeCoverage\Serialization\Serializer;
use SebastianBergmann\CodeCoverage\Test\Target\InvalidCodeCoverageTargetException;
use SebastianBergmann\CodeCoverage\Version;
use SebastianBergmann\Environment\Runtime;

final class Coverage
{
    /** @var string[] */
    public array $remoteReports = [];

    private ?CodeCoverage $total = null;

    private ?CodeCoverage $current = null;

    private ?Test $measured = null;

    private bool $showsUncovered;

    private bool $canLimitXdebug;

    /** @param array<string, string|null> $reports */
    private function __construct(public readonly array $reports, private readonly array $settings)
    {
        $this->canLimitXdebug = !Configuration::config()['include'];
        $this->showsUncovered = (bool) ($settings['show_uncovered'] ?? false);
    }

    /** @param array<string, string|null> $reports */
    public static function create(array $reports, Output $output): ?self
    {
        $reports = array_filter($reports, static fn(string $type) => str_starts_with($type, 'coverage'), ARRAY_FILTER_USE_KEY);
        $settings = Configuration::config()['coverage'];
        if ($reports && !($settings['enabled'] ?? true)) {
            $output->writeln('<pending>CodeCoverage is disabled in the configuration</pending>');
            return null;
        }
        return $reports ? new self($reports, $settings) : null;
    }

    /** @param \Codeception\Module[] $modules */
    public function startSuite(array $settings, array $modules): void
    {
        $options = $settings['coverage'] ?? [];
        if (!($options['enabled'] ?? false) || array_any($modules, static fn(object $module) => $module instanceof Remote)) {
            return;
        }
        $this->current = PhpCodeCoverageFactory::create($settings);
        if ($this->current->filter()->isEmpty()) {
            $this->current = null;
            Notification::warning('No code is covered, as no file matches `coverage: include:`', implode(', ', ($options['include'] ?? $options['whitelist']['include'] ?? []) ?: ['*']));
            return;
        }
        $this->canLimitXdebug && $this->limitXdebug($settings);
        $isOn = static fn(string $option) => (bool) ($options[$option] ?? false);
        $isOn('strict_covers_annotation') && $this->current->enableCheckForUnintentionallyCoveredCode();
        $isOn('ignore_deprecated_code') && $this->current->ignoreDeprecatedCode();
        $isOn('disable_code_coverage_ignore') && $this->current->disableAnnotationsForIgnoringCode();
        $this->showsUncovered = $this->showsUncovered || $isOn('show_uncovered');
    }

    /** Xdebug decides when it compiles a file, so the filter needs the files of all suites. */
    private function limitXdebug(array $current): void
    {
        $this->canLimitXdebug = false;
        if (!extension_loaded('xdebug') || !in_array('coverage', xdebug_info('mode'), true)) {
            return;
        }
        $prefixes = [];
        try {
            foreach ([$current, ...array_map(static fn(string $suite) => Configuration::suiteSettings($suite, Configuration::config()), Configuration::suites())] as $settings) {
                foreach ([[], ...array_values($settings['env'])] as $environment) {
                    $options = ($environment['coverage'] ?? []) + ($settings['coverage'] ?? []);
                    (($options['enabled'] ?? false) || ($options['include'] ?? $options['whitelist'] ?? false)) && $prefixes[serialize($options)] ??= Filter::prefixes(['coverage' => $options]);
                }
            }
        } catch (\Exception) {
            return;
        }
        xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, array_values(array_unique(array_merge(...array_values($prefixes)))));
    }

    public function endSuite(): void
    {
        $this->current && $this->merge($this->current);
        $this->current = null;
        PhpCodeCoverageFactory::clear();
    }

    public function start(Test $test): void
    {
        if ($this->current) {
            $test->codeCoverageStart();
            $this->measured = $test;
        }
    }

    public function stop(bool $hasPassed, float $time): ?CodeCoverageException
    {
        if (!$test = $this->measured) {
            return null;
        }
        $this->measured = null;
        try {
            self::analyse(static fn() => $test->codeCoverageEnd($hasPassed ? Test::STATUS_OK : Test::STATUS_FAIL, $time));
            return null;
        } catch (InvalidCodeCoverageTargetException $e) { // PHPUnit only warns as well
            $hasPassed && Notification::warning("{$e->getMessage()} in", Descriptor::getTestSignature($test));
            return null;
        } catch (CodeCoverageException $e) {
            return $hasPassed ? $e : null;
        }
    }

    public function merge(CodeCoverage $coverage): void
    {
        $this->total ? $this->total->merge($coverage) : $this->total = $coverage;
        Filter::setup($this->total); // c3 brings the cache directory of the web server
    }

    private function total(): CodeCoverage
    {
        $total = $this->total ??= PhpCodeCoverageFactory::create(Configuration::config());
        $this->showsUncovered ? $total->includeUncoveredFiles() : $total->excludeUncoveredFiles();
        self::analyse($total->getReport(...));
        return $total;
    }

    /** Ignores damaged entries of the cache. */
    private static function analyse(\Closure $analysis): void
    {
        $previous = null;
        $previous = set_error_handler(static function (int $level, string $message, string $file, int $line) use (&$previous): bool {
            return basename($file) === 'CachingSourceAnalyser.php' || ($previous && $previous($level, $message, $file, $line) !== false);
        });
        try {
            $analysis();
        } finally {
            restore_error_handler();
        }
    }

    public function print(Output $output): void
    {
        $this->remoteReports && $output->line("\nReports of remote code coverage:\n  " . implode("\n  ", $this->remoteReports));
        if ($this->remoteReports && !$this->total) {
            return;
        }
        $output->writeln($this->text($output->isDecorated()));
    }

    public function report(string $directory, Output $output): void
    {
        try {
            $coverage = $this->total();
        } catch (CodeCoverageException $e) {
            $this->remoteReports || throw $e;
            return; // a remote server doesn't need a driver on this side
        }
        $facade = class_exists(Report\Facade::class) ? Report\Facade::fromObject($coverage) : null;
        $generator = ', <a href="https://codeception.com">Codeception</a> and <a href="https://phpunit.de/">PHPUnit</a>';
        $version = PhpUnitVersion::id();
        $problem = null;
        foreach (array_filter($this->reports) as $type => $file) {
            $path = codecept_is_path_absolute($file) ? $file : $directory . $file;
            try {
                is_dir(dirname($path)) || @mkdir(dirname($path), 0o777, true);
                match ($type) {
                    'coverage-text' => @file_put_contents($path, $this->text(colors: false)) !== false || throw new ConfigurationException("Can't write the report to $path"),
                    'coverage-html' => $facade ? $facade->renderHtml($path, $generator, null, $this->thresholds()) : self::process(Report\Html\Facade::class, $coverage, $path, $generator, null, $this->thresholds()),
                    'coverage-xml' => $facade ? $facade->renderClover($path) : self::process(Report\Clover::class, $coverage, $path),
                    'coverage-cobertura' => $facade ? $facade->renderCobertura($path) : self::process(Report\Cobertura::class, $coverage, $path),
                    'coverage-crap4j' => $facade ? $facade->renderCrap4j($path) : self::process(Report\Crap4j::class, $coverage, $path),
                    'coverage-phpunit' => $facade ? $facade->renderXml($path, true, new Runtime(), new \DateTimeImmutable(), $version, Version::id(), $coverage->driverInformation()['name'], $coverage->driverInformation()['version']) : self::process(Report\Xml\Facade::class, $coverage, $path, $version),
                    default => class_exists(Report\PHP::class) ? new Report\PHP()->process($coverage, $path) : new Serializer()->serialize($path, $coverage),
                };
                $name = ['coverage' => 'Serialized', 'coverage-html' => 'HTML', 'coverage-xml' => 'XML', 'coverage-phpunit' => 'PHPUnit'][$type] ?? ucfirst(substr($type, strlen('coverage-')));
                $output->line("$name report generated in " . basename($path));
            } catch (\Exception $e) {
                $problem ??= $e;
            }
        }
        $problem && throw $problem;
    }

    /** Before php-code-coverage 14, each report is a class of its own that takes the coverage itself. */
    private static function process(string $report, CodeCoverage $coverage, string|bool $target, mixed ...$arguments): mixed
    {
        return new \ReflectionMethod($report, 'process')->invoke(new $report(...$arguments), $coverage, $target);
    }

    private function thresholds(): Report\Thresholds
    {
        return Report\Thresholds::from($this->settings['low_limit'] ?? 35, $this->settings['high_limit'] ?? 70);
    }

    private function text(bool $colors): string
    {
        $options = [$this->thresholds(), $this->showsUncovered, (bool) ($this->settings['show_only_summary'] ?? false)];
        return class_exists(Report\Facade::class)
            ? Report\Facade::fromObject($this->total())->renderText(null, ...[...$options, $colors])
            : self::process(Report\Text::class, $this->total(), $colors, ...$options);
    }
}

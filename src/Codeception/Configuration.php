<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Exception\ConfigurationException;
use Codeception\Internal\Config\Merge;
use Codeception\Internal\Config\Params;
use Codeception\Internal\Files;
use Codeception\Lib\Notification;
use Codeception\Util\Autoload;
use Symfony\Component\Yaml\Exception\ParseException;

class Configuration
{
    /** @var array<string, mixed> */
    public static array $defaultConfig = [
        'extends' => null,
        'actor_suffix' => 'Tester',
        'support_namespace' => null,
        'namespace' => '',
        'include' => [],
        'paths' => [],
        'extensions' => ['enabled' => [], 'config' => [], 'commands' => []],
        'modules' => [],
        'suites' => [],
        'groups' => [],
        'params' => [],
        'bootstrap' => false,
        'coverage' => [],
        'gherkin' => [],
        'settings' => [
            'colors' => true,
            'bootstrap' => false,
            'shuffle' => false,
            'strict_xml' => false,
            'report_useless_tests' => false,
            'release_stringable_step_arguments' => false,
            'backup_globals' => false,
            'convert_deprecations_to_exceptions' => false,
            'error_level' => 'E_ALL & ~E_DEPRECATED',
            'memory_limit' => null,
        ],
    ];

    /** @var array<string, mixed> */
    public static array $defaultSuiteSettings = [
        'actor' => null,
        'path' => null,
        'bootstrap' => false,
        'shuffle' => false,
        'error_level' => 'E_ALL & ~E_DEPRECATED',
        'report_useless_tests' => false,
        'release_stringable_step_arguments' => false,
        'convert_deprecations_to_exceptions' => false,
        'backup_globals' => false,
        'env' => [],
        'groups' => [],
        'formats' => [],
        'extensions' => ['enabled' => [], 'config' => []],
        'step_decorators' => Step\ConditionalAssertion::class,
        'modules' => ['enabled' => [], 'config' => [], 'depends' => [], 'disabled' => []],
    ];

    public static bool $lock = false;

    private static ?array $config = null;

    private static string $directory = '';

    private static string $file = '';

    /** Configurations that only include projects don't run the tests next to them. */
    private static bool $hasTests = true;

    /** @var array<string, array> */
    private static array $appended = [];

    private static ?array $params = [];

    private static array $overrides = [];

    /** @var array<string, array>|null */
    private static ?array $environments = null;

    private static ?array $suites = null;

    private static array $orphans = [];

    public static function config(?string $file = null, array $overrides = []): array
    {
        if (self::$config !== null && (($file === null && !$overrides) || self::$lock)) {
            return self::$config;
        }
        $given = $file;
        $file ??= self::$config === null ? (getcwd() ?: '.') : self::$file;
        if (is_dir($file)) {
            $file = rtrim($file, '/\\') . DIRECTORY_SEPARATOR . 'codeception.yml';
        }
        $dist = dirname($file) . DIRECTORY_SEPARATOR . 'codeception.dist.yml';
        if (!is_file($file) && !is_file($dist)) {
            throw new ConfigurationException($given === null
                ? "Configuration file could not be found: $file\nRun `codecept bootstrap` to initialize a project"
                : "Your configuration file `$given` could not be found.");
        }
        self::$directory = rtrim(realpath(dirname($file)) ?: dirname($file), '/\\') . DIRECTORY_SEPARATOR;
        self::$file = self::$directory . basename($file);
        self::$overrides = $overrides;

        self::$params = self::$environments = self::$suites = null;
        $parse = static fn() => Merge::deep(self::parse($dist, isProject: true), $file === $dist ? [] : self::parse($file, isProject: true));
        $own = $parse();
        self::$params = Params::load(array_values((array) ($own['params'] ?? [])));
        $config = Merge::all(self::$defaultConfig, $parse(), self::$appended[self::$file] ?? [], $overrides);
        $config['namespace'] = trim((string) $config['namespace'], '\\');
        self::$hasTests = isset($config['paths']['tests']) || !$config['include'];
        $config['paths'] += [
            'tests' => 'tests',
            'support' => $config['paths']['helpers'] ?? null,
        ];
        $config['paths']['output'] ??= $config['paths']['tests'] . '/_output';
        $config['paths']['support'] ??= $config['paths']['tests'] . '/_support';
        $config['paths']['data'] ??= $config['paths']['tests'] . '/_data';
        $config['paths']['envs'] ??= $config['paths']['tests'] . '/_envs';
        self::$config = $config;
        self::registerAutoloading();
        if ($config['bootstrap']) {
            $bootstrap = codecept_is_path_absolute($config['bootstrap']) ? $config['bootstrap'] : self::testsDir() . $config['bootstrap'];
            is_file($bootstrap) || throw new ConfigurationException("Bootstrap file $bootstrap can't be loaded");
            Application::loadConsole();
            require_once $bootstrap;
        }
        self::$config['include'] = array_map(codecept_relative_path(...), self::includes());
        return self::$config;
    }

    public static function file(): string
    {
        return self::$file;
    }

    public static function isEmpty(): bool
    {
        return self::$config === null || !self::$hasTests;
    }

    public static function exists(): bool
    {
        return self::$config !== null || is_file('codeception.yml') || is_file('codeception.dist.yml');
    }

    private static function registerAutoloading(): void
    {
        $namespace = self::config()['namespace'];
        Autoload::addNamespace(self::supportNamespace(), self::supportDir());
        Autoload::addNamespace($namespace, self::supportDir());
        Autoload::addNamespace('Codeception\Module', self::supportDir());
        if ($namespace !== '') {
            Autoload::addNamespace($namespace, self::testsDir());
        }
    }

    /** @param string[] $children */
    private static function parse(string $file, array $children = [], bool $isProject = false): array
    {
        if (!is_file($file)) {
            return [];
        }
        $config = self::getConfFromContents(Files::read($file), $file);
        if (isset($config['extends'])) {
            $parent = codecept_is_path_absolute($config['extends']) ? $config['extends'] : dirname($file) . '/' . $config['extends'];
            if (self::$params === null && str_contains($config['extends'], '%')) { // the params aren't known yet
                return $config;
            }
            if ($isProject && !is_file($parent)) {
                $path = realpath($file) ?: $file;
                isset(self::$orphans[$path]) || Notification::warning("Configuration file $config[extends] does not exist, extended by", $path);
                self::$orphans[$path] = true;
                return $config;
            }
            is_file($parent) || throw new ConfigurationException("Configuration file $config[extends] does not exist, which $file extends");
            $parent = realpath($parent) ?: $parent;
            $children[] = realpath($file) ?: $file;
            in_array($parent, $children, true) && throw new ConfigurationException("Configuration file $parent extends itself");
            $config = Merge::deep(self::parse($parent, $children, $isProject), $config);
        }
        return $config;
    }

    protected static function getConfFromContents(string $contents, string $filename = '(.yml)'): array
    {
        try {
            $config = Params::parseYaml($contents, self::$params) ?? [];
            return is_array($config) ? $config : throw new ConfigurationException("Configuration file $filename is invalid");
        } catch (ParseException $e) {
            throw new ConfigurationException("Error loading Yaml config from $filename\n \n{$e->getMessage()}", previous: $e);
        }
    }

    public static function append(array $config = []): array
    {
        self::$config = Merge::all(self::config(), $config);
        self::$appended[self::$file] = Merge::deep(self::$appended[self::$file] ?? [], $config);
        return self::$config;
    }

    public static function override(array $config): array
    {
        self::$overrides = Merge::deep(self::$overrides, $config);
        return self::append($config);
    }

    /** @return array<string, mixed> given on the command line */
    public static function overrides(): array
    {
        return self::$overrides;
    }

    public static function mergeConfigs(array $base, array $override): array
    {
        return Merge::deep($base, $override);
    }

    public static function isExtensionEnabled(string $class): bool
    {
        return array_any(self::config()['extensions']['enabled'], static fn(array|string $entry) => ltrim(is_array($entry) ? (string) key($entry) : $entry, '\\') === ltrim($class, '\\'));
    }

    /** @return array<string, string> */
    public static function suites(): array
    {
        $files = array_map(
            static fn(string $file) => explode('.suite', basename($file))[0],
            self::$hasTests ? Files::matching(self::testsDir(), '*.suite.yml', '*.suite.dist.yml') : [],
        );
        sort($files);
        $names = array_unique([...array_map(strval(...), array_keys(self::config()['suites'])), ...$files]);
        return array_combine($names, $names);
    }

    public static function suiteSettings(string $suite, array $config, ?string $env = null): array
    {
        in_array($suite, self::$suites ?? [], true) || in_array($suite, self::$suites = self::suites(), true) || throw new ConfigurationException("Suite '$suite' could not be found");

        $file = self::testsDir() . "$suite.suite";
        $settings = Merge::all(self::$defaultSuiteSettings, self::sharedWithSuites($config), $config['suites'][$suite] ?? [], self::parse("$file.dist.yml"), self::parse("$file.yml"));
        $overrides = self::sharedWithSuites(self::$overrides) + array_diff_key(self::$overrides, self::$defaultConfig);
        $settings['env'] = Merge::all($settings['env'], self::$environments ??= self::environments(), $overrides['env'] ?? []);
        foreach ($env === null ? [] : explode(',', $env) as $name) {
            array_key_exists($name, $settings['env']) || throw new ConfigurationException("Environment $name is not defined for suite $suite");
            $settings = Merge::deep($settings, $settings['env'][$name] ?? []);
        }
        $settings = Merge::all($settings, $overrides, self::$overrides['suites'][$suite] ?? []);

        $settings['name'] = $settings['suite'] = $suite;
        $settings['current_environment'] = $env;
        $settings['namespace'] = trim((string) ($settings['namespace'] ?? $config['namespace']), '\\');
        $settings['support_namespace'] ??= $config['support_namespace'];
        $settings['suite_namespace'] = trim($settings['namespace'] . '\\' . ucfirst($suite), '\\');
        $settings['path'] = self::testsDir() . match ($settings['path']) {
            null, '' => $suite . DIRECTORY_SEPARATOR,
            '.' => '',
            default => rtrim($settings['path'], '/\\') . DIRECTORY_SEPARATOR,
        };
        $bootstrap = $settings['bootstrap'];
        if ($bootstrap && $bootstrap === $config['settings']['bootstrap'] && !is_file($settings['path'] . $bootstrap) && is_file(self::testsDir() . $bootstrap)) {
            $settings['bootstrap'] = self::testsDir() . $bootstrap;
        }
        $settings['actor'] ??= $settings['class_name'] ?? null;

        return $settings;
    }

    private static function sharedWithSuites(array $config): array
    {
        return array_intersect_key($config, array_flip(['modules', 'coverage', 'gherkin', 'groups', 'env', 'extensions'])) + ($config['settings'] ?? []);
    }

    /** @return string[] */
    public static function modules(array $settings): array
    {
        $names = [];
        foreach ($settings['modules']['enabled'] ?? [] as $key => $module) {
            $names[] = is_array($module) ? (string) key($module) : (is_string($key) ? $key : $module);
        }
        return array_values(array_unique(array_diff($names, $settings['modules']['disabled'] ?? [])));
    }

    /** @return array<string, array> */
    private static function environments(): array
    {
        $environments = [];
        foreach (Files::matching(self::envsDir(), '*.yml', '*/*.yml') as $file) {
            $environments[basename(basename($file, '.yml'), '.dist')][str_ends_with($file, '.dist.yml') ? 0 : 1] = self::parse($file);
        }
        return array_map(static fn(array $files) => Merge::deep($files[0] ?? [], $files[1] ?? []), $environments);
    }

    /** @return string[] */
    public static function includes(): array
    {
        $found = [];
        foreach (self::config()['include'] as $pattern) {
            if (!preg_match('~[?*]~', $pattern)) {
                $path = rtrim(codecept_absolute_path($pattern), '/\\');
                $found = [...$found, ...is_dir($path) && !self::isProject($path) ? self::findProjects($path) ?: [$path] : [$path]];
                continue;
            }
            $projects = array_merge(...array_map(
                static fn(string $match) => is_dir($match) ? self::findProjects($match) : [preg_replace('~[/\\\\]codeception(\.dist)?\.yml$~', '', $match) ?? $match],
                Files::matchingInProject($pattern),
            ));
            $found = [...$found, ...$projects ?: throw new ConfigurationException("Configuration file(s) could not be found in \"$pattern\"")];
        }
        return array_values(array_unique($found));
    }

    private static function isProject(string $path): bool
    {
        return is_file($path) || is_file("$path/codeception.yml") || is_file("$path/codeception.dist.yml");
    }

    /** @return string[] */
    private static function findProjects(string $directory): array
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME),
            static fn(string $path, mixed $key, \RecursiveDirectoryIterator $files) => $files->hasChildren() && !in_array(basename($path), ['vendor', 'node_modules'], true) && basename($path)[0] !== '.',
        ), \RecursiveIteratorIterator::SELF_FIRST);
        return array_values(array_filter([$directory, ...iterator_to_array($iterator, false)], self::isProject(...)));
    }

    public static function supportNamespace(): string
    {
        $config = self::config();
        return trim($config['namespace'] . '\\' . $config['support_namespace'], '\\');
    }

    public static function projectDir(): string
    {
        return self::$directory ?: getcwd() . DIRECTORY_SEPARATOR;
    }

    public static function testsDir(): string
    {
        return self::path('tests');
    }

    public static function dataDir(): string
    {
        return self::path('data');
    }

    public static function supportDir(): string
    {
        return self::path('support');
    }

    public static function envsDir(): string
    {
        return self::path('envs');
    }

    public static function outputDir(): string
    {
        self::config()['paths']['output'] || throw new ConfigurationException('Path for output is empty, set `paths: output:`');
        $directory = self::path('output');
        if (!is_dir($directory) && !@mkdir($directory, 0o777, true) && !is_dir($directory)) {
            throw new ConfigurationException("Output directory `$directory` can't be created, please check its permissions");
        }
        is_writable($directory) || throw new ConfigurationException("Output directory `$directory` isn't writable, please check its permissions");
        return $directory;
    }

    private static function path(string $name): string
    {
        $path = rtrim(self::config()['paths'][$name], '/\\');
        $inProject = self::$directory . ltrim($path, '/\\');
        // version 5 took /tests as relative to the project
        if (codecept_is_path_absolute($path) && ($name === 'output' || is_dir($path) || !is_dir($inProject))) {
            return $path . DIRECTORY_SEPARATOR;
        }
        return Files::normalize($inProject) . DIRECTORY_SEPARATOR;
    }
}

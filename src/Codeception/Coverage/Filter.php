<?php

declare(strict_types=1);

namespace Codeception\Coverage;

use Codeception\Configuration;
use Codeception\Exception\ConfigurationException;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Filter as PhpUnitFilter;

class Filter
{
    private readonly PhpUnitFilter $filter;

    private static string|false|null $cache = null;

    public function __construct(CodeCoverage $coverage)
    {
        $this->filter = $coverage->filter();
    }

    public static function setup(CodeCoverage $coverage): self
    {
        self::$cache ??= self::cache();
        self::$cache ? $coverage->cacheStaticAnalysis(self::$cache) : $coverage->doNotCacheStaticAnalysis();
        return new self($coverage);
    }

    private static function cache(): string|false
    {
        $file = @tmpfile();
        $user = $file ? fstat($file)['uid'] ?? null : null;
        $directory = sys_get_temp_dir() . "/codeception-coverage-$user";
        @mkdir($directory, 0o700);
        if ($user === null || is_link($directory) || !is_dir($directory)) {
            return false;
        }
        // the cache is unserialized, so no other user may write to it
        $isPrivate = PHP_OS_FAMILY === 'Windows' || (@fileowner($directory) === $user && ((int) @fileperms($directory) & 0o022) === 0);
        return $isPrivate ? $directory : false;
    }

    public function whiteList(array $config): self
    {
        $this->filter->includeFiles(self::files(...self::patterns($config)));
        return $this;
    }

    public static function prefixes(array $config): array
    {
        [$include, $exclude] = self::patterns($config);
        $prefixes = array_map(static fn(string $pattern) => realpath($path = self::base(self::absolute($pattern))) ?: $path, $include);
        $links = array_filter(self::files($include, $exclude), static fn(string $file) => !array_any($prefixes, static fn(string $prefix) => str_starts_with($file, $prefix)));
        return [...$prefixes, ...$links];
    }

    private static function patterns(array $config): array
    {
        $coverage = $config['coverage'] ?? [];
        $coverage += array_filter($coverage['whitelist'] ?? []);
        foreach (['include', 'exclude'] as $key) {
            is_array($coverage[$key] ??= []) || throw new ConfigurationException("Error parsing yaml. Config `coverage: $key:` should be an array");
        }
        return $coverage['include']
            ? [array_values($coverage['include']), array_values($coverage['exclude'])]
            : [['*'], [...array_values($coverage['exclude']), ...array_filter(['vendor', codecept_relative_path(Configuration::testsDir())])]];
    }

    /** @return list<string> */
    private static function files(array $include, array $exclude): array
    {
        $excluded = array_map(static fn(string $pattern) => self::regex($pattern) . '(?:/.*)?$~', $exclude);
        $isExcluded = static fn(string $path) => array_any($excluded, static fn(string $regex) => preg_match($regex, strtr($path, '\\', '/')) === 1);
        $files = array_merge(...array_map(static fn(string $pattern) => self::find($pattern, $isExcluded), $include));
        return array_map(static fn(string $file) => (string) realpath($file), array_values(array_filter($files, static fn(string $file) => !$isExcluded($file))));
    }

    public function blackList(array $config): self
    {
        return $this;
    }

    public function getFilter(): PhpUnitFilter
    {
        return $this->filter;
    }

    /** @return string[] */
    private static function find(string $pattern, \Closure $isExcluded): array
    {
        $path = self::absolute($pattern);
        if (!str_contains($pattern, '*')) {
            return is_file($path) ? [$path] : (is_dir($path) ? self::find(rtrim($pattern, '/\\') . '/*', $isExcluded) : []);
        }
        $directory = self::base($path);
        if (!is_dir($directory)) {
            return [];
        }
        $regex = self::regex($pattern) . '$~';
        $isAnyFile = !str_ends_with($path, '*');
        $files = [];
        $entries = new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME),
            static fn(string $path, mixed $key, \RecursiveDirectoryIterator $entries) => !$entries->hasChildren() || !$isExcluded($path),
        );
        foreach (new \RecursiveIteratorIterator($entries, flags: \RecursiveIteratorIterator::CATCH_GET_CHILD) as $file) {
            if (($isAnyFile || str_ends_with($file, '.php')) && preg_match($regex, strtr($file, '\\', '/'))) {
                $files[] = $file;
            }
        }
        return $files;
    }

    private static function base(string $path): string
    {
        return str_contains($path, '*') ? dirname(strstr($path, '*', true) . 'x') : $path;
    }

    private static function regex(string $pattern): string
    {
        return '~^' . str_replace('\*', '.*', preg_quote(strtr(self::absolute($pattern), '\\', '/'), '~'));
    }

    private static function absolute(string $pattern): string
    {
        return Configuration::projectDir() . preg_replace('~^(?:\.?[/\\\\])+|[/\\\\]+$~', '', $pattern);
    }
}

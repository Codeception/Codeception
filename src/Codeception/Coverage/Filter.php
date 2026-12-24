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

    public function __construct(CodeCoverage $coverage)
    {
        $this->filter = $coverage->filter();
    }

    public static function setup(CodeCoverage $coverage): self
    {
        return new self($coverage);
    }

    public function whiteList(array $config): self
    {
        $coverage = $config['coverage'] ?? [];
        $coverage += array_filter($coverage['whitelist'] ?? []);
        foreach (['include', 'exclude'] as $key) {
            is_array($coverage[$key] ??= []) || throw new ConfigurationException("Error parsing yaml. Config `coverage: $key:` should be an array");
        }
        $excluded = array_map(static fn(string $pattern) => self::regex($pattern) . '(?:/.*)?$~', array_values($coverage['exclude']));
        foreach ($coverage['include'] as $pattern) {
            foreach (self::find($pattern) as $file) {
                array_any($excluded, static fn(string $regex) => preg_match($regex, strtr($file, '\\', '/')) === 1) || $this->filter->includeFile((string) realpath($file));
            }
        }
        return $this;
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
    private static function find(string $pattern): array
    {
        $path = self::absolute($pattern);
        if (!str_contains($pattern, '*')) {
            return is_file($path) ? [$path] : (is_dir($path) ? self::find("$pattern/*") : []);
        }
        $directory = dirname(strstr($path, '*', true) . 'x');
        if (!is_dir($directory)) {
            return [];
        }
        $regex = self::regex($pattern) . '$~';
        $isAnyFile = !str_ends_with($path, '*');
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME)) as $file) {
            if (($isAnyFile || str_ends_with($file, '.php')) && preg_match($regex, strtr($file, '\\', '/'))) {
                $files[] = $file;
            }
        }
        return $files;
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

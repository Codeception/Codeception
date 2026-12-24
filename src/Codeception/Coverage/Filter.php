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
        $excluded = array_flip(array_merge(...array_map(self::find(...), array_values($coverage['exclude']))));
        foreach ($coverage['include'] as $pattern) {
            $this->filter->includeFiles(array_values(array_filter(self::find($pattern), static fn(string $file) => !isset($excluded[$file]))));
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
        $pattern = rtrim($pattern, '/\\');
        $path = Configuration::projectDir() . ltrim($pattern, '/\\');
        if (!str_contains($pattern, '*')) {
            return is_file($path) ? [(string) realpath($path)] : (is_dir($path) ? self::find("$pattern/*") : []);
        }
        $directory = dirname(strstr($path, '*', true) . 'x');
        if (!is_dir($directory)) {
            return [];
        }
        $regex = '~^' . str_replace('\*', '.*', preg_quote(strtr($path, '\\', '/'), '~')) . '$~';
        $isAnyFile = !str_ends_with($pattern, '*');
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME)) as $file) {
            if (($isAnyFile || str_ends_with($file, '.php')) && preg_match($regex, strtr($file, '\\', '/'))) {
                $files[] = (string) realpath($file);
            }
        }
        return $files;
    }
}

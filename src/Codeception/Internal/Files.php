<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Exception\ConfigurationException;

final class Files
{
    /** @return string[] */
    public static function matching(string $directory, string ...$patterns): array
    {
        is_dir($directory) && !is_readable($directory) && throw new ConfigurationException("Directory $directory isn't readable, please check its permissions");
        return array_merge(...array_map(static function (string $pattern) use ($directory): array {
            // a directory that exists is a name, not a pattern
            [$name, $pattern] = is_dir(dirname($directory . $pattern)) ? [dirname($directory . $pattern) . '/', basename($pattern)] : [$directory, $pattern];
            return glob(preg_replace('~[\[*?]~', '[$0]', $name) . $pattern) ?: [];
        }, $patterns));
    }

    public static function isLoop(string $directory): bool
    {
        return is_link($directory) && ($target = realpath($directory)) && ($parent = realpath(dirname($directory))) && str_starts_with(self::unify($parent), self::unify($target));
    }

    /** @return string[] */
    public static function matchingInProject(string $pattern): array
    {
        return codecept_is_path_absolute($pattern) ? self::matching('', $pattern) : self::matching(codecept_root_dir(), $pattern);
    }

    public static function read(string $file): string
    {
        $content = @file_get_contents($file);
        return $content === false ? throw new ConfigurationException("File $file isn't readable, please check its permissions") : $content;
    }

    public static function normalize(string $path): string
    {
        $segments = [];
        $path = codecept_is_path_absolute($path) ? $path : getcwd() . "/$path";
        foreach (explode('/', strtr($path, DIRECTORY_SEPARATOR, '/')) as $segment) {
            match ($segment) {
                '.' => null,
                '..' => array_pop($segments),
                default => $segments[] = $segment,
            };
        }
        return implode(DIRECTORY_SEPARATOR, $segments);
    }

    /** Ends with a slash, so that /tests2 isn't taken for a part of /tests. */
    public static function unify(string $path): string
    {
        return rtrim(strtr($path, DIRECTORY_SEPARATOR, '/'), '/') . '/';
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Lib\SelfUpdate;

final class GithubReleaseStrategy
{
    /**
     * @param array<array{version: string, require?: array<string, string>}> $releases
     * @return string[]
     */
    public static function findUpdates(array $releases, string $current, string $php = PHP_VERSION): array
    {
        $versions = array_column(array_filter($releases, static fn(array $release) => preg_match('~^v?(\d+)[\d.]*$~', $release['version'], $match)
            && $match[1] === strtok($current, '.')
            && version_compare(ltrim($release['version'], 'v'), $current, '>')
            && self::satisfies($php, $release['require']['php'] ?? '*')), 'version');
        usort($versions, static fn(string $a, string $b) => version_compare(ltrim($b, 'v'), ltrim($a, 'v')));
        return $versions;
    }

    public static function expandMinified(array $releases): array
    {
        $expanded = [];
        $release = [];
        foreach ($releases as $changes) {
            $release = array_filter([...$release, ...$changes], static fn(mixed $value) => $value !== '__unset');
            $expanded[] = $release;
        }
        return $expanded;
    }

    private static function satisfies(string $version, string $constraint): bool
    {
        return array_any(explode('|', str_replace('||', '|', $constraint)), static function (string $range) use ($version): bool {
            preg_match_all('~(?:[<>=!^]+\s*)?[^\s,]+~', $range, $bounds);
            return $bounds[0] && array_all($bounds[0], static fn(string $bound) => match (true) {
                $bound === '*' => true,
                (bool) preg_match('~^\^\s*(\d+)(.*)$~', $bound, $match) => version_compare($version, $match[1] . $match[2], '>=') && version_compare($version, (string) ($match[1] + 1), '<'),
                (bool) preg_match('#^~(((?:\d+\.)*?)(\d+)(?:\.\d+)?)$#', $bound, $match) => version_compare($version, $match[1], '>=') && version_compare($version, $match[2] . ($match[3] + 1), '<'),
                str_ends_with($bound, '.*') => str_starts_with($version, substr($bound, 0, -1)),
                (bool) preg_match('~^([<>]=?|!=|=)?\s*([\d.]+)$~', $bound, $match) => version_compare($version, $match[2], $match[1] ?: '='),
                default => false,
            });
        });
    }
}

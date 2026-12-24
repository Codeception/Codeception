<?php

declare(strict_types=1);

namespace Codeception\Util;

class PathResolver
{
    public static function getRelativeDir(string $path, string $projDir, string $dirSep = DIRECTORY_SEPARATOR): string
    {
        $isWindows = $dirSep === '\\';
        if ($isWindows) {
            [$drive, $rest] = self::splitDrive($path);
            [$projectDrive, $projDir] = self::splitDrive($projDir);
            if (strcasecmp($drive, $projectDrive) !== 0) {
                return $path;
            }
            [$path, $projDir] = str_replace('/', '\\', [$rest, $projDir]);
        }
        if (str_starts_with($path, $dirSep) !== str_starts_with($projDir, $dirSep)) {
            return $path;
        }
        if (rtrim($path, $dirSep) === rtrim($projDir, $dirSep)) {
            return '';
        }
        $from = explode($dirSep, rtrim($projDir, $dirSep));
        $to = explode($dirSep, $path);
        $equal = $isWindows ? static fn(string $a, string $b) => strcasecmp($a, $b) === 0 : static fn(string $a, string $b) => $a === $b;
        while ($from && count($to) > 1 && $equal($from[0], $to[0])) {
            array_shift($from);
            array_shift($to);
        }
        return str_repeat("..$dirSep", count($from)) . implode($dirSep, $to);
    }

    public static function isPathAbsolute(string $path): bool
    {
        return (bool) preg_match('~^(?:[/\\\\]|[a-z]:[/\\\\]|\w+://)~i', $path);
    }

    private static function splitDrive(string $path): array
    {
        return preg_match('~^([a-z]:)(.*)$~is', $path, $match) ? [$match[1], $match[2]] : ['', $path];
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Internal\Config;

use Codeception\Configuration;

final class Projects
{
    /** Directory of the project that is run, which includes the others. */
    public static string $root = '';

    /** @return iterable<string|null, array> */
    public static function load(?string $file = null, array $overrides = [], array $shared = []): iterable
    {
        self::$root = Configuration::projectDir();
        $root = rtrim(self::$root, DIRECTORY_SEPARATOR);
        $file = $file === null ? $root : Configuration::file();
        $queue = Configuration::includes();
        $seen = [realpath($root) ?: $root];
        yield null => Configuration::config();
        try {
            while ($queue) {
                $path = array_shift($queue);
                if (in_array($real = realpath($path) ?: $path, $seen, true)) {
                    continue;
                }
                $seen[] = $real;
                $config = Configuration::config($path, $shared + $overrides);
                array_unshift($queue, ...array_diff(Configuration::includes(), $queue));
                yield $path => $config;
            }
        } finally {
            count($seen) > 1 && Configuration::config($file, $overrides);
        }
    }
}

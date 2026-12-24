<?php

declare(strict_types=1);

namespace Codeception\Util;

/**
 * Really basic class to store data in global array and use it in Cests/Tests.
 *
 * ```php
 * <?php
 * Fixtures::add('user1', ['name' => 'davert']);
 * Fixtures::get('user1');
 * Fixtures::exists('user1');
 * ```
 */
class Fixtures
{
    protected static array $fixtures = [];

    public static function add(string $name, $data): void
    {
        self::$fixtures[$name] = $data;
    }

    public static function get(string $name)
    {
        return self::$fixtures[$name] ?? throw new \RuntimeException("$name not found in fixtures");
    }

    public static function exists(string $name): bool
    {
        return isset(self::$fixtures[$name]);
    }

    public static function cleanup(string $name = ''): void
    {
        self::$fixtures = $name === '' ? [] : array_diff_key(self::$fixtures, [$name => true]);
    }
}

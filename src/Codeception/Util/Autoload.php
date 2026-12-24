<?php

declare(strict_types=1);

namespace Codeception\Util;

/**
 * Autoloader, which is fully compatible with PSR-4,
 * and can be used to autoload your `Helper`, `Page`, and `Step` classes.
 */
class Autoload
{
    /** @var array<string, list<string>> */
    protected static array $map = [];

    /**
     * Adds a base directory for a namespace prefix.
     *
     * Example:
     *
     * ```php
     * <?php
     * // app\Codeception\UserHelper will be loaded from '/path/to/helpers/UserHelper.php'
     * Autoload::addNamespace('app\Codeception', '/path/to/helpers');
     *
     * // LoginPage will be loaded from '/path/to/pageobjects/LoginPage.php'
     * Autoload::addNamespace('', '/path/to/pageobjects');
     *
     * Autoload::addNamespace('app\Codeception', '/path/to/controllers');
     * ```
     *
     * @param string $prefix The namespace prefix.
     * @param string $baseDir A base directory for class files in the namespace.
     * @param bool $prepend If true, prepend the base directory to the stack instead of appending it;
     *                      this causes it to be searched first rather than last.
     */
    public static function addNamespace(string $prefix, string $baseDir, bool $prepend = false): void
    {
        self::$map || spl_autoload_register(static function (string $class): void {
            static::load($class);
        });
        $prefix = ltrim(trim($prefix, '\\') . '\\', '\\');
        $directory = rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR;
        $directories = self::$map[$prefix] ?? [];
        if (!in_array($directory, $directories, true)) {
            self::$map[$prefix] = $prepend ? [$directory, ...$directories] : [...$directories, $directory];
        }
    }

    public static function load(string $class): string|false
    {
        $namespace = $class;
        do {
            $namespace = substr($namespace, 0, (int) strrpos($namespace, '\\'));
            $prefix = $namespace === '' ? '' : "$namespace\\";
            foreach (self::$map[$prefix] ?? [] as $directory) {
                $file = $directory . strtr(substr($class, strlen($prefix)), '\\', DIRECTORY_SEPARATOR) . '.php';
                if (static::requireFile($file)) {
                    return $file;
                }
            }
        } while ($namespace !== '');
        return false;
    }

    protected static function requireFile(string $file): bool
    {
        if (!is_file($file)) {
            return false;
        }
        require_once $file;
        return true;
    }
}

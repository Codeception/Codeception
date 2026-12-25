<?php

declare(strict_types=1);

namespace Codeception\Internal;

use PHPUnit\Framework\TestCase;

final class TestCaseMethods
{
    /** @var array<string, bool>|null */
    private static ?array $foreign = null;

    private static string $class = '';

    /** @var list<\ReflectionMethod> */
    private static array $methods = [];

    /**
     * @param class-string $class
     * @return list<\ReflectionMethod>
     */
    public static function of(string $class): array
    {
        if (self::$class !== $class) {
            $foreign = self::foreign();
            self::$methods = [];
            foreach (\Closure::bind(static fn() => get_class_methods($class), null, $class)() as $name) {
                if (!isset($foreign[$name]) || (!$foreign[$name] && !is_a(TestCase::class, new \ReflectionMethod($class, $name)->class, true))) {
                    self::$methods[] = new \ReflectionMethod($class, $name);
                }
            }
            self::$class = $class;
        }
        return self::$methods;
    }

    /**
     * @param class-string $class
     * @return list<string>
     */
    public static function publicNamesOf(string $class): array
    {
        $foreign = self::foreign();
        return array_values(array_filter(get_class_methods($class), static fn(string $name) => !isset($foreign[$name])));
    }

    /** @return array<string, bool> */
    private static function foreign(): array
    {
        if (self::$foreign === null) {
            self::$foreign = [];
            foreach (new \ReflectionClass(TestCase::class)->getMethods() as $method) {
                $method->isPrivate() || self::$foreign[$method->name] = $method->isFinal();
            }
        }
        return self::$foreign;
    }
}

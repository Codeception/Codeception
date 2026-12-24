<?php

declare(strict_types=1);

namespace Codeception\Internal;

use PHPUnit\Framework\SkippedWithMessageException;
use PHPUnit\Metadata\Api\Requirements;
use PHPUnit\Runner\DeprecationCollector\Facade as DeprecationCollector;

final class PhpUnit
{
    /** Assertions and test cases of PHPUnit rely on its configuration. */
    public static function prepare(): void
    {
        self::silence();
        \PHPUnit\TextUI\Configuration\Registry::init(
            new \PHPUnit\TextUI\CliArguments\Builder(...self::emitterArguments(\PHPUnit\TextUI\CliArguments\Builder::class))->fromParameters([]),
            \PHPUnit\TextUI\XmlConfiguration\DefaultConfiguration::create(),
            ...self::emitterArguments(\PHPUnit\TextUI\Configuration\Registry::class, 'init', 2),
        );
    }

    private static function silence(): void
    {
        $facade = \PHPUnit\Event\Facade::instance();
        if (property_exists($facade, 'emitter')) {
            $methods = array_map(
                static fn(\ReflectionMethod $method) => "public function $method->name(...\$_): {$method->getReturnType()} {}",
                new \ReflectionClass(\PHPUnit\Event\Emitter::class)->getMethods(),
            );
            $emitter = eval('return new class implements \PHPUnit\Event\Emitter {' . implode($methods) . '};');
            new \ReflectionProperty($facade, 'emitter')->setValue($facade, $emitter);
        }
    }

    /** PHPUnit passes its event emitter around since version 13.4. */
    private static function emitterArguments(string $class, string $method = '__construct', int $position = 0): array
    {
        return method_exists($class, $method) && new \ReflectionMethod($class, $method)->getNumberOfParameters() > $position ? [\PHPUnit\Event\Facade::emitter()] : [];
    }

    public static function skipUnlessRequirementsAreMet(string $class, string $method): void
    {
        $missing = new Requirements(...self::emitterArguments(Requirements::class))->requirementsNotSatisfiedFor($class, $method);
        $missing && throw new SkippedWithMessageException(implode("\n", $missing));
    }

    /** Only the error handler of PHPUnit tells the test cases about deprecations, which they may expect. */
    public static function addDeprecation(string $message): void
    {
        $collector = DeprecationCollector::collector();
        if (property_exists($collector, 'deprecations')) {
            (fn() => $this->deprecations[] = $message)->call($collector);
        }
    }
}

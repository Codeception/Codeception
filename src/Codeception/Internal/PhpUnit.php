<?php

declare(strict_types=1);

namespace Codeception\Internal;

use PHPUnit\Framework\SkippedWithMessageException;
use PHPUnit\Metadata\Api\Requirements;
use PHPUnit\Runner\DeprecationCollector\Collector;
use PHPUnit\Runner\DeprecationCollector\Facade as DeprecationCollector;

final class PhpUnit
{
    /** Assertions and test cases of PHPUnit rely on its configuration. */
    public static function prepare(): void
    {
        self::silence();
        // versions before 13.4 don't take the emitter, and PHP ignores surplus arguments
        \PHPUnit\TextUI\Configuration\Registry::init(
            new \PHPUnit\TextUI\CliArguments\Builder(\PHPUnit\Event\Facade::emitter())->fromParameters([]),
            \PHPUnit\TextUI\XmlConfiguration\DefaultConfiguration::create(),
            \PHPUnit\Event\Facade::emitter(),
        );
    }

    private static function silence(): void
    {
        $facade = new \ReflectionClass(\PHPUnit\Event\Facade::class);
        if ($facade->hasProperty('emitter')) {
            $methods = array_map(
                static fn(\ReflectionMethod $method) => "public function $method->name(...\$_): {$method->getReturnType()} {}",
                new \ReflectionClass(\PHPUnit\Event\Emitter::class)->getMethods(),
            );
            $emitter = eval('return new class implements \PHPUnit\Event\Emitter {' . implode('', $methods) . '};');
            // the constructors load the classes of all events
            $instance = $facade->getStaticPropertyValue('instance') ?? $facade->newInstanceWithoutConstructor();
            $facade->getProperty('emitter')->setValue($instance, $emitter);
            $facade->setStaticPropertyValue('instance', $instance);
            new \ReflectionProperty(DeprecationCollector::class, 'collector')->setValue(null, new \ReflectionClass(Collector::class)->newInstanceWithoutConstructor());
        }
    }

    public static function skipUnlessRequirementsAreMet(\ReflectionClass $class, \ReflectionMethod $method): void
    {
        $missing = new Requirements(\PHPUnit\Event\Facade::emitter())->requirementsNotSatisfiedFor($class->name, $method->name);
        $missing && throw new SkippedWithMessageException(implode("\n", $missing));
    }

    /** Only the error handler of PHPUnit tells the test cases about deprecations, which they may expect. */
    public static function addDeprecation(string $message): void
    {
        $collector = DeprecationCollector::collector();
        if ($message !== '' && property_exists($collector, 'deprecations')) {
            (fn() => $this->deprecations[] = $message)->call($collector);
        }
    }
}

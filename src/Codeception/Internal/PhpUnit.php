<?php

declare(strict_types=1);

namespace Codeception\Internal;

use PHPUnit\Event\Code\TestDox;
use PHPUnit\Event\Code\TestDoxBuilder;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Facade;
use PHPUnit\Event\TestData\DataFromDataProvider;
use PHPUnit\Event\TestData\DataFromTestDependency;
use PHPUnit\Event\TestData\TestDataCollection;
use PHPUnit\Framework\SkippedWithMessageException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Metadata\Api\Requirements;
use PHPUnit\Metadata\Parser\Registry as MetadataRegistry;
use PHPUnit\Runner\DeprecationCollector\Collector;
use PHPUnit\Runner\DeprecationCollector\Facade as DeprecationCollector;
use PHPUnit\TextUI\CliArguments\Builder;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Configuration\Merger;
use PHPUnit\TextUI\Configuration\Registry;
use PHPUnit\TextUI\XmlConfiguration\DefaultConfiguration;

final class PhpUnit
{
    /** Assertions and test cases of PHPUnit rely on its configuration. */
    public static function prepare(): void
    {
        self::silence();
        $registry = new \ReflectionClass(Registry::class);
        $emitter = Facade::emitter();
        $sources = static fn() => [new Builder($emitter)->fromParameters([]), DefaultConfiguration::create()];
        if (!$registry->hasProperty('instance')) {
            // versions before 13.4 don't take the emitter, and PHP ignores surplus arguments
            Registry::init(...[...$sources(), $emitter]);
            return;
        }
        $configuration = new \ReflectionClass(Configuration::class)->newLazyProxy(static fn() => new Merger($emitter)->merge(...$sources()));
        $registry->setStaticPropertyValue('instance', $configuration);
    }

    private static function silence(): void
    {
        $facade = new \ReflectionClass(Facade::class);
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

    /** Sets the description that PHPUnit would create for its events, which nothing receives. */
    public static function run(TestCase $case): void
    {
        static $describe = null, $run = null;
        $describe ??= \Closure::bind(static function (TestCase $case, TestMethod $method): void {
            $case->testValueObjectForEvents = $method;
        }, null, TestCase::class);
        $describe($case, self::describe($case));
        // renamed in PHPUnit 13.4
        $run ??= method_exists($case, 'runBare') ? 'runBare' : 'runLifecycle';
        $case->$run();
    }

    private static function describe(TestCase $case): TestMethod
    {
        $reflection = method_exists($case, $case->name()) ? new \ReflectionMethod($case, $case->name()) : null;
        $data = [];
        if ($case->usesDataProvider()) {
            $data[] = DataFromDataProvider::from($case->dataName(), '', '');
        }
        if ($case->hasDependencyInput()) {
            $data[] = DataFromTestDependency::from('');
        }
        return new TestMethod(
            $case::class,
            $case->name(),
            ($reflection ? $reflection->getFileName() : false) ?: 'unknown',
            $reflection ? (int) $reflection->getStartLine() : 0,
            new \ReflectionClass(TestDox::class)->newLazyProxy(static fn() => TestDoxBuilder::fromTestCase($case)),
            MetadataRegistry::parser()->forClassAndMethod($case::class, $case->name()),
            TestDataCollection::fromArray($data),
        );
    }

    public static function skipUnlessRequirementsAreMet(\ReflectionClass $class, \ReflectionMethod $method): void
    {
        $missing = new Requirements(Facade::emitter())->requirementsNotSatisfiedFor($class->name, $method->name);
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

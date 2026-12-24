<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use Codeception\Exception\InjectionException;
use Codeception\Lib\Di;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\UnitTestCase;

final class DiTest extends UnitTestCase
{
    public function testBuildsWhatIsNeeded(): void
    {
        $di = new Di();
        $car = $di->instantiate(Car::class);
        self::assertSame([$car->engine, $car], [$di->get(Engine::class), $di->instantiate('\\' . Car::class)]);
        self::assertSame($car->engine, $car->injected);
        self::assertSame('red', $car->color);
        self::assertNull($di->get(Unused::class));
    }

    public function testArgumentsMakeANewObject(): void
    {
        $di = new Di();
        $first = $di->instantiate(Car::class);
        $second = $di->instantiate(Car::class, [new Engine(), 'blue']);
        self::assertNotSame($first, $second);
        self::assertSame(['blue', $second], [$second->color, $di->get(Car::class)]);
    }

    public function testObjectsMayBeProvided(): void
    {
        $di = new Di($parent = new Di());
        $parent->set($engine = new Engine());
        $di->set($replacement = new class () extends Unused {
        }, Unused::class);
        self::assertSame([$engine, $replacement], [$di->instantiate(Car::class)->engine, $di->get(Unused::class)]);
        self::assertNull($parent->get(Car::class));
    }

    public static function impossible(): iterable
    {
        yield 'cycle' => [Chicken::class, "cyclic dependencies for class '" . Chicken::class . "'"];
        yield 'missing class' => ['Shop\Missing', '"Shop\Missing" does not exist'];
        yield 'missing dependency' => [NeedsMissing::class, '"Shop\Missing" does not exist'];
        yield 'dependency of a dependency' => [NeedsFactory::class, "Failed to resolve dependency '" . Factory::class . "'"];
        yield 'interface' => [NeedsInterface::class, "Failed to resolve dependency 'Countable'"];
        yield 'scalar' => [NeedsText::class, NeedsText::class . "::__construct(): Parameter 'text' must have default value"];
    }

    #[DataProvider('impossible')]
    public function testExplainsWhatIsImpossible(string $class, string $message): void
    {
        $di = new Di();
        for ($i = 0; $i < 2; $i++) {
            try {
                $di->instantiate($class);
                self::fail('It should not be possible');
            } catch (InjectionException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function testAbstractClassesHaveNoInstance(): void
    {
        self::assertNull(new Di()->instantiate(\Countable::class));
    }

    public function testCompletesArguments(): void
    {
        $di = new Di();
        $function = new \ReflectionFunction(static fn($first, Engine $engine, ?\Shop\Missing $optional = null, int $number = 5, ...$rest) => null);
        $arguments = $di->resolve($function, ['given', 3 => 7]);
        self::assertSame(['given', $di->get(Engine::class)], array_slice($arguments, 0, 2));
        self::assertSame(7, $arguments[3]);
        self::assertCount(4, $arguments);
    }
}

class Engine
{
}

class Unused
{
}

class Car
{
    public ?Engine $injected = null;

    public function __construct(public readonly Engine $engine, public readonly string $color = 'red')
    {
    }

    protected function _inject(Engine $engine): void
    {
        $this->injected = $engine;
    }
}

class Chicken
{
    public function __construct(Egg $egg)
    {
    }
}

class Egg
{
    public function __construct(Chicken $chicken)
    {
    }
}

class NeedsInterface
{
    public function __construct(\Countable $list)
    {
    }
}

class NeedsMissing
{
    public function _inject(\Shop\Missing $missing): void
    {
    }
}

class Factory
{
    private function __construct()
    {
    }
}

class NeedsFactory
{
    public function _inject(Factory $factory): void
    {
    }
}

class NeedsText
{
    public function __construct(string $text)
    {
    }
}

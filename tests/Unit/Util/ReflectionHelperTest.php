<?php

declare(strict_types=1);

namespace Tests\Unit\Util;

use Codeception\Codecept;
use Codeception\Util\ReflectionHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\UnitTestCase;

final class ReflectionHelperTest extends UnitTestCase
{
    public function testReachesPrivateMembers(): void
    {
        $object = new Child();
        ReflectionHelper::setPrivateProperty($object, 'secret', 'new');
        self::assertSame('new', ReflectionHelper::readPrivateProperty($object, 'secret'), 'declared by the parent');
        self::assertSame('new', ReflectionHelper::readPrivateProperty($object, 'secret', Guarded::class));
        self::assertSame('new!', ReflectionHelper::invokePrivateMethod($object, 'shout', ['!'], Guarded::class));

        self::assertSame('old!', ReflectionHelper::invokePrivateMethod(new Guarded(), 'shout', ['!']));
        self::assertSame(1, ReflectionHelper::readPrivateProperty((object) ['dynamic' => 1], 'dynamic'));
    }

    #[TestWith(['missing', null])]
    #[TestWith(['secret', ''])]
    public function testRejectsUnknownMembers(string $property, ?string $class): void
    {
        $this->expectException(\ReflectionException::class);
        ReflectionHelper::readPrivateProperty(new Child(), $property, $class);
    }

    public function testRejectsMethodsOfUnknownClasses(): void
    {
        $this->expectException(\ReflectionException::class);
        ReflectionHelper::invokePrivateMethod(new Guarded(), 'shout', ['!'], '');
    }

    public function testMethodsNeedAnObjectOrAClass(): void
    {
        $this->expectExceptionMessage("shout() can't be called without an object or a class");
        ReflectionHelper::invokePrivateMethod(null, 'shout');
    }

    public function testNamesClasses(): void
    {
        self::assertSame('Child', ReflectionHelper::getClassShortName(new Child()));
        self::assertSame('ReflectionHelper', ReflectionHelper::getClassShortName(new ReflectionHelper()));
    }

    #[DataProvider('parameters')]
    public function testDescribesParameters(\Closure $function, ?string $class, string $default): void
    {
        $parameter = new \ReflectionParameter($function, 0);
        self::assertSame($class, ReflectionHelper::getClassFromParameter($parameter));
        self::assertSame($default, ReflectionHelper::getDefaultValue($parameter));
    }

    public static function parameters(): iterable
    {
        yield 'required object' => [static fn(Child $a) => 1, Child::class, 'null'];
        yield 'own class' => [new Child()->compare(...), Child::class, 'null'];
        yield 'required string' => [static fn(string $a) => 1, null, "''"];
        yield 'required int' => [static fn(int $a) => 1, null, '0'];
        yield 'required bool' => [static fn(bool $a) => 1, null, 'false'];
        yield 'required array' => [static fn(array $a) => 1, null, '[]'];
        yield 'required nullable' => [static fn(?string $a) => 1, null, 'null'];
        yield 'untyped' => [static fn($a) => 1, null, 'null'];
        yield 'null' => [static fn(?Child $a = null) => 1, Child::class, 'NULL'];
        yield 'text that looks like code' => [static fn(string $a = 'it\'s $x {$y} http://a/b ü') => 1, null, '\'it\\\'s $x {$y} http://a/b ü\''];
        yield 'constant of the class' => [new Child()->withOwnConstant(...), null, '\\' . Guarded::class . '::LEVEL'];
        yield 'constant of another class' => [static fn(string $a = Codecept::VERSION) => 1, null, '\\' . Codecept::class . '::VERSION'];
        yield 'inherited constant' => [new Child()->withInheritedConstant(...), null, '\\' . Guarded::class . '::LEVEL'];
        yield 'private constant' => [new Child()->withPrivateConstant(...), null, "'hidden'"];
        yield 'name of the class that uses a trait' => [new Child()->withClassName(...), null, var_export(Child::class, true)];
        yield 'global constant' => [static fn(int $a = PHP_INT_MAX) => 1, null, '\PHP_INT_MAX'];
        yield 'global constant that is missing' => [static fn(int $a = \MISSING) => 1, null, '\MISSING'];
        yield 'constant that is missing' => [static fn(int $a = MISSING) => 1, null, '\MISSING'];
        yield 'enumeration' => [static fn(Level $a = Level::High) => 1, Level::class, '\\' . Level::class . '::High'];
    }

    #[DataProvider('values')]
    public function testWritesValuesAsCode(mixed $value, string $code): void
    {
        self::assertSame($code, ReflectionHelper::phpEncodeValue($value));
        self::assertEquals($value, eval("return $code;"));
    }

    public static function values(): iterable
    {
        yield [0, '0'];
        yield [1.0, '1.0'];
        yield [false, 'false'];
        yield [null, 'NULL'];
        yield ['$a "ü" \\ \'', '\'$a "ü" \\\\ \\\'\''];
        yield [['a', ['b' => 1, 5 => null]], "['a', ['b' => 1, 5 => NULL]]"];
        yield [[], '[]'];
        yield [Level::High, '\\' . Level::class . '::High'];
    }

    public function testObjectsHaveNoCode(): void
    {
        self::assertSame('null', ReflectionHelper::phpEncodeValue(new Child()));
    }
}

enum Level
{
    case High;
}

trait Named
{
    public function withClassName(string $class = __CLASS__): void
    {
    }
}

class Guarded
{
    public const int LEVEL = 3;

    private string $secret = 'old';

    private function shout(string $end): string
    {
        return $this->secret . $end;
    }

    public function withOwnConstant(int $level = self::LEVEL): void
    {
    }
}

class Child extends Guarded
{
    use Named;

    private const string SECRET = 'hidden';

    public function withInheritedConstant(int $level = parent::LEVEL): void
    {
    }

    public function withPrivateConstant(string $secret = self::SECRET): void
    {
    }

    public function compare(self $other): void
    {
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Test;

use Codeception\Actor;
use Codeception\Attribute\DataProvider as Source;
use Codeception\Attribute\ExampleRow;
use Codeception\Attribute\Examples;
use Codeception\Attribute\Given;
use Codeception\Attribute\Then;
use Codeception\Attribute\When;
use Codeception\Exception\InvalidTestException;
use Codeception\Scenario;
use Codeception\Test\Cest;
use Codeception\Test\DataProvider;
use Codeception\Test\Unit;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\UnitTestCase;

final class DataProviderTest extends UnitTestCase
{
    private static function read(string $method, string $class = ParametrizedCest::class): ?array
    {
        return DataProvider::getDataForMethod(new \ReflectionMethod($class, $method));
    }

    public function testCollectsData(): void
    {
        self::assertNull(self::read('plain'));
        self::assertSame([['a', 1], ['b', 2]], self::read('examples'));
        self::assertSame([['a'], 'first' => [1], ['static'], ['other']], self::read('everything'));
        self::assertSame([], self::read('nothing'));
        self::assertSame([['a', 5], ['b', 6], [1]], self::read('annotated'));
        self::assertSame([['name' => 'a', 'value' => null]], self::read('namedExample'));
        self::assertSame([['a', 1], ['b', 2], ['name' => 'c']], self::read('list'));
        self::assertSame([['a', 1]], self::read('listOfOne'));
        self::assertSame([[1]], self::read('own'));
        self::assertSame([['made']], self::read('inherited', ChildCest::class));
        self::assertSame(['a' => [1]], self::read('testIt', RowsTest::class));
        self::assertSame([['own']], DataProvider::getDataForMethod(new \ReflectionMethod(OwnRowsCest::class, 'testRows'), new \ReflectionClass(OwnRowsCest::class)));
    }

    #[TestWith(['missing', "DataProvider 'unknown'"])]
    #[TestWith(['failing', "DataProvider 'offline' for Tests\Unit\Test\ParametrizedCest::failing has failed: No connection"])]
    #[TestWith(['wrong', 'must return iterable data, got string'])]
    #[TestWith(['malformed', 'Data provider "a::b::c" specified for Tests\Unit\Test\ParametrizedCest::malformed is invalid'])]
    public function testExplainsMistakes(string $method, string $message): void
    {
        $this->expectException(InvalidTestException::class);
        $this->expectExceptionMessage($message);
        self::read($method);
    }

    public function testAttributesHaveNamedArguments(): void
    {
        $method = new \ReflectionMethod(new class () {
            #[Source(methodName: 'rows'), Given(description: 'a shop'), When(description: 'I buy'), Then(description: 'I pay')]
            public function test(): void
            {
            }
        }, 'test');
        self::assertCount(4, array_map(static fn(\ReflectionAttribute $attribute) => $attribute->newInstance(), $method->getAttributes()));
    }

    public function testPassesTheActorFirst(): void
    {
        $I = new class (new Scenario(new Cest(new ParametrizedCest(), 'plain', __FILE__))) extends Actor {
        };
        foreach (['optional', 'mixed'] as $method) {
            self::assertSame([[$I]], DataProvider::getDataForMethod(new \ReflectionMethod(ActorCest::class, $method), null, $I));
        }
        self::assertSame([[null]], self::read('optional', ActorCest::class));
    }
}

class ParametrizedCest
{
    public function plain(): void
    {
    }

    #[Examples('a', 1)]
    #[Examples('b', 2)]
    public function examples(): void
    {
    }

    #[Examples('a')]
    #[Source('named')]
    #[Source('fixed')]
    #[Source('Tests\Unit\Test\OtherData::rows')]
    public function everything(): void
    {
    }

    /**
     * @example ["a", 5]
     * @example ["b", 6]
     * @dataProvider numbers
     */
    public function annotated(): void
    {
    }

    #[Source('::numbers')]
    public function own(): void
    {
    }

    #[Source('offline')]
    public function failing(): void
    {
    }

    #[Examples(name: 'a', value: null)]
    public function namedExample(): void
    {
    }

    #[Examples(['a', 1], ['b', 2])]
    #[ExampleRow(name: 'c')]
    public function list(): void
    {
    }

    #[Examples(['a', 1])]
    public function listOfOne(): void
    {
    }

    #[Source('none')]
    public function nothing(): void
    {
    }

    #[Source('made')]
    public function inherited(): void
    {
    }

    #[Source('unknown')]
    public function missing(): void
    {
    }

    #[Source('text')]
    public function wrong(): void
    {
    }

    #[Source('a::b::c')]
    public function malformed(): void
    {
    }

    protected function named(): iterable
    {
        yield 'first' => [1];
    }

    private static function fixed(): array
    {
        return [['static']];
    }

    protected function numbers(): array
    {
        return [[1]];
    }

    protected function offline(): iterable
    {
        yield [1];
        throw new \RuntimeException('No connection');
    }

    protected function none(): array
    {
        return [];
    }

    protected function made(): array
    {
        return [['made']];
    }

    protected function text(): string
    {
        return 'text';
    }
}

final class ChildCest extends ParametrizedCest
{
}

final class RowsTest extends Unit
{
    #[Source('rows')]
    public function testIt(): void
    {
    }

    protected function rows(): array
    {
        return ['a' => [1]];
    }
}

abstract class RowsCest
{
    #[Source('rows')]
    public function testRows(): void
    {
    }

    abstract protected function rows(): array;
}

final class OwnRowsCest extends RowsCest
{
    protected function rows(): array
    {
        return [['own']];
    }
}

final class OtherData
{
    public function __construct(string $needed)
    {
    }

    private function rows(): array
    {
        return [['other']];
    }
}

class ActorCest
{
    #[Source('optionalActor')]
    public function optional(): void
    {
    }

    #[Source('anyActor')]
    public function mixed(): void
    {
    }

    protected function optionalActor($I = null): array
    {
        return [[$I]];
    }

    protected function anyActor(mixed $I): array
    {
        return [[$I]];
    }
}

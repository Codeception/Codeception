<?php

declare(strict_types=1);

namespace Tests\Unit\Test;

use Codeception\Attribute\DataProvider as Source;
use Codeception\Attribute\ExampleRow;
use Codeception\Attribute\Examples;
use Codeception\Exception\InvalidTestException;
use Codeception\Test\DataProvider;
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

final class OtherData
{
    private function rows(): array
    {
        return [['other']];
    }
}

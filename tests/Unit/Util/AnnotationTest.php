<?php

declare(strict_types=1);

namespace Tests\Unit\Util;

use Codeception\Attribute\Examples;
use Codeception\Attribute\Skip;
use Codeception\Util\Annotation;
use Codeception\Util\Shared\Namespaces;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\UnitTestCase;

final class AnnotationTest extends UnitTestCase
{
    #[DataProvider('comments')]
    public function testReadsComments(string $comment, array $expected): void
    {
        self::assertSame($expected, Annotation::fetchAllAnnotationsFromDocblock($comment));
        foreach ($expected as $name => $values) {
            self::assertSame($values, Annotation::fetchAnnotationsFromDocblock($name, $comment));
        }
    }

    public static function comments(): iterable
    {
        yield 'one line' => ['/** @group fast */', ['group' => ['fast']]];
        yield 'several values in their order' => ["/**\n * Text\n * @env a\n * @group x\n * @env b\n */", ['env' => ['a', 'b'], 'group' => ['x']]];
        yield 'values are optional' => ["/**\n * @skip\n * @group x\n */", ['skip' => [''], 'group' => ['x']]];
        yield 'plain text' => ["@user ann\n@param key", ['user' => ['ann'], 'param' => ['key']]];
        yield 'nothing' => ['/** mail@example.com */', []];
    }

    public function testReadsClassesAndMethods(): void
    {
        $class = Annotation::forClass(Annotated::class);
        self::assertSame('ann', $class->fetch('author'));
        self::assertSame(['one', 'two'], $class->fetchAll('tag'));
        self::assertNull($class->fetch('missing'));
        self::assertSame([], $class->fetchAll('missing'));

        $method = Annotation::forMethod(new Annotated(), 'method');
        self::assertSame('int', $method->fetch('return'));
        self::assertSame(['$a', '$b'], $method->fetchAll('param'));
        self::assertNull(Annotation::forMethod(Annotated::class, 'plain')->fetch('return'));
    }

    public function testReadsNamesOfReporters(): void
    {
        $method = Annotation::forMethod(Annotated::class, 'reported');
        self::assertSame(['77', '1', ['5', '6']], [$method->fetch('tr-case'), $method->fetch('acme.id'), $method->fetchAll('tl-case')]);
        self::assertSame([null, []], [$method->fetch('author'), $method->fetchAll('case')]);
    }

    public function testKnowsAttributesWithoutArguments(): void
    {
        $method = Annotation::forMethod(Annotated::class, 'skipped');
        self::assertSame(['', [], null], [$method->fetch('skip'), $method->fetchAll('skip'), $method->fetch('incomplete')]);
    }

    public function testReadsRowsOfExamples(): void
    {
        self::assertSame([['a', 1]], Annotation::forMethod(Annotated::class, 'row')->fetchAll('example'));
        self::assertSame('a', Annotation::forMethod(Annotated::class, 'row')->fetch('example'));
        self::assertSame([['a', 1], ['name' => 'b']], Annotation::forMethod(Annotated::class, 'rows')->fetchAll('examples'));
        self::assertSame([['a'], ['b']], Annotation::forMethod(Annotated::class, 'list')->fetchAll('example'));
    }

    #[TestWith([\Countable::class])]
    #[TestWith([Namespaces::class])]
    #[TestWith([\RoundingMode::class])]
    public function testReadsAnythingLikeAClass(string $class): void
    {
        self::assertNull(Annotation::forClass($class)->fetch('author'));
    }

    public function testRejectsUnknownClasses(): void
    {
        $this->expectExceptionObject(new \ReflectionException('Class "Missing" does not exist'));
        Annotation::forClass('Missing');
    }

    #[DataProvider('values')]
    public function testReadsStructuredValues(string $text, ?array $expected): void
    {
        self::assertSame($expected, Annotation::arrayValue($text));
    }

    public static function values(): iterable
    {
        yield 'JSON object' => ['{ "code": 200, "tags": ["a"] }', ['code' => 200, 'tags' => ['a']]];
        yield 'JSON list' => ['["a", null, true]', ['a', null, true]];
        yield 'Doctrine style' => ['(code="200", mail = "ann@example.com")', ['code' => '200', 'mail' => 'ann@example.com']];
    }
}

/**
 * @author ann
 * @tag one
 * @tag two
 */
class Annotated
{
    /**
     * @param $a
     * @param $b
     * @return int
     */
    public function method($a, $b)
    {
    }

    public function plain()
    {
    }

    /**
     * @authors ann, bob
     * @tr-case 77
     * @tl-case 5
     * @tl-case 6
     * @acme.id 1
     */
    public function reported()
    {
    }

    #[Skip]
    public function skipped()
    {
    }

    #[Examples('a', 1)]
    public function row()
    {
    }

    #[Examples('a', 1)]
    #[Examples(name: 'b')]
    public function rows()
    {
    }

    #[Examples(['a'], ['b'])]
    public function list()
    {
    }
}

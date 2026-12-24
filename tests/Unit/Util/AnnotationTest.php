<?php

declare(strict_types=1);

namespace Tests\Unit\Util;

use Codeception\Util\Annotation;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\UnitTestCase;

final class AnnotationTest extends UnitTestCase
{
    #[DataProvider('comments')]
    public function testReadsComments(string $comment, array $expected): void
    {
        $this->assertSame($expected, Annotation::fetchAllAnnotationsFromDocblock($comment));
        foreach ($expected as $name => $values) {
            $this->assertSame($values, Annotation::fetchAnnotationsFromDocblock($name, $comment));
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
        $this->assertSame('ann', $class->fetch('author'));
        $this->assertSame(['one', 'two'], $class->fetchAll('tag'));
        $this->assertNull($class->fetch('missing'));
        $this->assertSame([], $class->fetchAll('missing'));

        $method = Annotation::forMethod(new Annotated(), 'method');
        $this->assertSame('int', $method->fetch('return'));
        $this->assertSame(['$a', '$b'], $method->fetchAll('param'));
        $this->assertNull(Annotation::forMethod(Annotated::class, 'plain')->fetch('return'));
    }

    #[DataProvider('values')]
    public function testReadsStructuredValues(string $text, ?array $expected): void
    {
        $this->assertSame($expected, Annotation::arrayValue($text));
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
}

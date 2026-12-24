<?php

declare(strict_types=1);

namespace Tests\Unit\Util;

use Codeception\Util\Template;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\UnitTestCase;

final class TemplateTest extends UnitTestCase
{
    #[DataProvider('texts')]
    public function testFillsPlaceholders(string $text, array $values, string $expected): void
    {
        $template = new Template($text);
        array_walk($values, static fn(mixed $value, string $name) => $template->place($name, $value));
        $this->assertSame($expected, $template->produce());
    }

    public static function texts(): iterable
    {
        yield 'every occurrence' => ['{{a}}{{b}}{{a}}', ['a' => 'x', 'b' => 'y'], 'xyx'];
        yield 'values of nested arrays' => ['Hello, {{user.name.first}}', ['user' => ['name' => ['first' => 'Ann']]], 'Hello, Ann'];
        yield 'values are not searched for placeholders' => ['{{a}}', ['a' => '{{b}}', 'b' => 'x'], '{{b}}'];
        yield 'unknown names stay' => ['{{a}} {{b.c}}', ['a' => 'x', 'b' => ['d' => 'y']], 'x {{b.c}}'];
        yield 'values without a text form stay' => ['{{a}}', ['a' => ['x']], '{{a}}'];
    }

    public function testDelimitersCanBeChosen(): void
    {
        $template = new Template('%name% {{name}}', '%', '%');
        $this->assertSame('Ann {{name}}', $template->place('name', 'Ann')->produce());
        $this->assertSame('Ann', $template->getVar('name'));
    }
}

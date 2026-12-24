<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\Double\PageGenerator;
use Tests\Support\UnitTestCase;

final class ClassnameTest extends UnitTestCase
{
    #[TestWith(['Login', ['namespace' => 'Shop', 'support_namespace' => 'Support'], 'Shop\Support\LoginPage'])]
    #[TestWith(['LoginPage', ['support_namespace' => 'Support'], 'Support\LoginPage'])]
    #[TestWith(['LoginPage.php', null, '\LoginPage'])]
    public function testNamesGeneratedClasses(string $name, ?array $settings, string $expected): void
    {
        self::assertSame($expected, new PageGenerator($name, $settings)->produce());
    }
}

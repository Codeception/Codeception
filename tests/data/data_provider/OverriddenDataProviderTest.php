<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class ParentDataProviderClass extends TestCase
{
    /**
     * @dataProvider provideOverriddenData
     */
    public function testOverriddenDataProvider(string $thing): void
    {
        self::assertSame('child', $thing);
    }

    /**
     * @dataProvider provideInheritedData
     */
    public function testInheritedDataProvider(string $thing): void
    {
        self::assertSame('parent', $thing);
    }

    protected function provideOverriddenData(): array
    {
        return [
            'parent' => ['parent']
        ];
    }

    private function provideInheritedData(): array
    {
        return [
            'parent' => ['parent']
        ];
    }
}

class OverriddenDataProviderTest extends ParentDataProviderClass
{
    protected function provideOverriddenData(): array
    {
        return [
            'child' => ['child']
        ];
    }
}

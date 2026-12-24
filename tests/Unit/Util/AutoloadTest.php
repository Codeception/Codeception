<?php

declare(strict_types=1);

namespace Tests\Unit\Util;

use Codeception\Util\Autoload;
use Tests\Support\UnitTestCase;

final class AutoloadTest extends UnitTestCase
{
    protected function setUp(): void
    {
        FakeAutoload::$files = [];
    }

    private function files(string ...$files): void
    {
        FakeAutoload::$files = $files;
    }

    private static function load(string $class): string|false
    {
        return self::slashes(FakeAutoload::load($class) ?: '') ?: false;
    }

    public function testLooksIntoTheDirectoriesOfTheMostSpecificNamespaceFirst(): void
    {
        FakeAutoload::addNamespace('Auto\Shop', '/shop/src');
        FakeAutoload::addNamespace('\Auto\Shop\\', '/shop/tests/');
        FakeAutoload::addNamespace('Auto\Shop\Cart', '/cart');
        $this->files('/shop/src/Item.php', '/shop/tests/ItemTest.php', '/cart/Item.php', '/shop/src/Cart/Total.php');

        self::assertSame('/shop/src/Item.php', self::load('Auto\Shop\Item'));
        self::assertSame('/shop/tests/ItemTest.php', self::load('Auto\Shop\ItemTest'));
        self::assertSame('/cart/Item.php', self::load('Auto\Shop\Cart\Item'));
        self::assertSame('/shop/src/Cart/Total.php', self::load('Auto\Shop\Cart\Total'), 'falls back to the outer namespace');
        self::assertFalse(self::load('Auto\Shopping\Item'), 'a name that starts alike is another namespace');
        self::assertFalse(self::load('Auto\Shop\Missing'));
    }

    public function testDirectoriesMayTakePrecedenceOverEarlierOnes(): void
    {
        FakeAutoload::addNamespace('Auto\Order', '/first');
        FakeAutoload::addNamespace('Auto\Order', '/second', true);
        $this->files('/first/A.php', '/second/A.php', '/first/B.php');
        self::assertSame('/second/A.php', self::load('Auto\Order\A'));
        self::assertSame('/first/B.php', self::load('Auto\Order\B'));
    }

    public function testClassesMayLackANamespace(): void
    {
        FakeAutoload::addNamespace('', '/global');
        FakeAutoload::addNamespace('Auto\Deep', '/deep');
        $this->files('/global/Auto/Deep/B.php', '/global/AutoC.php');
        self::assertSame('/global/AutoC.php', self::load('AutoC'));
        self::assertSame('/global/Auto/Deep/B.php', self::load('Auto\Deep\B'));
    }

    public function testIsUsedByPhp(): void
    {
        $file = $this->write('lib/Loaded.php', '<?php namespace Auto\Real; class Loaded {}');
        Autoload::addNamespace('Auto\Real', dirname($file));
        self::assertTrue(class_exists('Auto\Real\Loaded'));
        self::assertFalse(class_exists('Auto\Real\Missing'));
    }
}

final class FakeAutoload extends Autoload
{
    public static array $files = [];

    protected static function requireFile(string $file): bool
    {
        return in_array(strtr($file, DIRECTORY_SEPARATOR, '/'), self::$files, true);
    }
}

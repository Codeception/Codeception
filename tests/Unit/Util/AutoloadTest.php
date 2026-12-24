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

    public function testLooksIntoTheDirectoriesOfTheMostSpecificNamespaceFirst(): void
    {
        FakeAutoload::addNamespace('Auto\Shop', '/shop/src');
        FakeAutoload::addNamespace('\Auto\Shop\\', '/shop/tests/');
        FakeAutoload::addNamespace('Auto\Shop\Cart', '/cart');
        $this->files('/shop/src/Item.php', '/shop/tests/ItemTest.php', '/cart/Item.php', '/shop/src/Cart/Total.php');

        $this->assertSame('/shop/src/Item.php', FakeAutoload::load('Auto\Shop\Item'));
        $this->assertSame('/shop/tests/ItemTest.php', FakeAutoload::load('Auto\Shop\ItemTest'));
        $this->assertSame('/cart/Item.php', FakeAutoload::load('Auto\Shop\Cart\Item'));
        $this->assertSame('/shop/src/Cart/Total.php', FakeAutoload::load('Auto\Shop\Cart\Total'), 'falls back to the outer namespace');
        $this->assertFalse(FakeAutoload::load('Auto\Shopping\Item'), 'a name that starts alike is another namespace');
        $this->assertFalse(FakeAutoload::load('Auto\Shop\Missing'));
    }

    public function testDirectoriesMayTakePrecedenceOverEarlierOnes(): void
    {
        FakeAutoload::addNamespace('Auto\Order', '/first');
        FakeAutoload::addNamespace('Auto\Order', '/second', true);
        $this->files('/first/A.php', '/second/A.php');
        $this->assertSame('/second/A.php', FakeAutoload::load('Auto\Order\A'));
    }

    public function testClassesMayLackANamespace(): void
    {
        FakeAutoload::addNamespace('', '/global');
        $this->files('/global/Auto/Deep/B.php', '/global/AutoC.php');
        $this->assertSame('/global/AutoC.php', FakeAutoload::load('AutoC'));
        $this->assertSame('/global/Auto/Deep/B.php', FakeAutoload::load('Auto\Deep\B'));
    }

    public function testIsUsedByPhp(): void
    {
        $file = $this->write('lib/Loaded.php', '<?php namespace Auto\Real; class Loaded {}');
        Autoload::addNamespace('Auto\Real', dirname($file));
        $this->assertTrue(class_exists('Auto\Real\Loaded'));
        $this->assertFalse(class_exists('Auto\Real\Missing'));
    }
}

final class FakeAutoload extends Autoload
{
    public static array $files = [];

    protected static function requireFile(string $file): bool
    {
        return in_array($file, self::$files, true);
    }
}

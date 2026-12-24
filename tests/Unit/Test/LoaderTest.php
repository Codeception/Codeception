<?php

declare(strict_types=1);

namespace Tests\Unit\Test;

use Codeception\Exception\ConfigurationException;
use Codeception\Test\Descriptor;
use Codeception\Test\Loader;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\UnitTestCase;

final class LoaderTest extends UnitTestCase
{
    protected function setUp(): void
    {
        $this->write('shop/BuyCept.php', '<?php');
        $this->write('CartCest.php', '<?php class LoaderCartCest { function adds() {} function removes() {} }');
        $this->write('PriceTest.php', '<?php class LoaderPriceTest extends PHPUnit\Framework\TestCase { function testVat() {} }');
        $this->write('notes.txt');
    }

    public static function files(): iterable
    {
        yield 'file' => ['shop/BuyCept.php', ['BuyCept']];
        yield 'without extension' => ['shop/BuyCept', ['BuyCept']];
        yield 'without suffix' => ['Cart', ['LoaderCartCest:adds', 'LoaderCartCest:removes']];
        yield 'test case' => ['PriceTest.php', ['LoaderPriceTest:testVat']];
    }

    #[DataProvider('files')]
    public function testLoadsAFile(string $file, array $expected): void
    {
        foreach ([$file, "{$this->directory()}/$file"] as $path) {
            $loader = new Loader(['path' => $this->directory() . '/']);
            $loader->loadTest($path);
            self::assertSame($expected, array_map(Descriptor::getTestSignature(...), $loader->getTests()));
        }
    }

    public function testRefusesOtherFiles(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('notes.txt` is not supported');
        new Loader(['path' => $this->directory() . '/'])->loadTest('notes.txt');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Test;

use Codeception\Exception\ConfigurationException;
use Codeception\Test\Descriptor;
use Codeception\Test\Loader;
use Codeception\Test\Loader\ClaimsFiles;
use Codeception\Test\Loader\LoaderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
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

    public function testAsksFormatsThatClaimFilesBeforeTheBuiltInOnes(): void
    {
        $this->write('claimed/ScriptTest.php', '<?php // script');
        $this->write('claimed/VatTest.php', '<?php class LoaderVatTest extends PHPUnit\Framework\TestCase { function testVat() {} }');
        $format = new class implements ClaimsFiles {
            /** @var string[] */
            public static array $loaded = [];

            public function claims(string $filename): bool
            {
                return str_ends_with($filename, 'Test.php') && str_contains((string) file_get_contents($filename), '// script');
            }

            public function getPattern(): string
            {
                return '~\.script$~';
            }

            public function loadTests(string $filename): void
            {
                self::$loaded[] = basename($filename);
            }

            public function getTests(): array
            {
                return [];
            }
        };
        $loader = new Loader(['path' => $this->directory() . '/claimed', 'formats' => [$format::class]]);
        $loader->loadTests();
        self::assertSame(['ScriptTest.php'], $format::$loaded);
        self::assertSame(['LoaderVatTest:testVat'], array_map(Descriptor::getTestSignature(...), $loader->getTests()));
    }

    #[TestWith([new Loader\Cept(), 'MissingCept.php'])]
    #[TestWith([new Loader\Gherkin(), 'missing.feature'])]
    public function testTellsWhichFileIsNotReadable(LoaderInterface $loader, string $file): void
    {
        $this->expectExceptionObject(new ConfigurationException("File $file isn't readable, please check its permissions"));
        $loader->loadTests($file);
    }
}

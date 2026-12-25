<?php

declare(strict_types=1);

namespace Tests\Unit\Coverage;

use Codeception\Configuration;
use Codeception\Coverage\Filter;
use Codeception\Exception\ConfigurationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Filter as Files;
use Tests\Support\UnitTestCase;

final class FilterTest extends UnitTestCase
{
    protected function setUp(): void
    {
        foreach (['codeception.yml', 'src/A.php', 'src/readme.md', 'src/Deep/B.php', 'src/Deep/BTest.php', 'src/Deep/legacy.inc', 'src/.hidden.php', 'lib/A.php', 'vendor/acme/V.php', 'tests/ATest.php'] as $file) {
            $this->write($file);
        }
        Configuration::config($this->directory());
    }

    protected function tearDown(): void
    {
        Configuration::config(dirname(__DIR__, 3));
        parent::tearDown();
    }

    /** @return string[] */
    private function select(array $coverage): array
    {
        $filter = Filter::setup(new CodeCoverage($this->createStub(Driver::class), new Files()))->whiteList(['coverage' => $coverage])->blackList([]);
        $files = array_map(codecept_relative_path(...), $filter->getFilter()->files());
        sort($files);
        return $files;
    }

    public static function patterns(): iterable
    {
        yield 'file' => [['include' => ['src/A.php']], ['src/A.php']];
        yield 'leading dot' => [['include' => ['src/*'], 'exclude' => ['./src/Deep']], ['src/.hidden.php', 'src/A.php']];
        yield 'leading slash' => [['include' => ['/src/A.php']], ['src/A.php']];
        yield 'directory' => [['include' => ['src/Deep']], ['src/Deep/B.php', 'src/Deep/BTest.php']];
        yield 'trailing slash' => [['include' => ['src/Deep/']], ['src/Deep/B.php', 'src/Deep/BTest.php']];
        yield 'depth' => [['include' => ['src/*/*.php']], ['src/Deep/B.php', 'src/Deep/BTest.php']];
        yield 'any depth' => [['include' => ['src/*']], ['src/.hidden.php', 'src/A.php', 'src/Deep/B.php', 'src/Deep/BTest.php']];
        yield 'mask' => [['include' => ['src/*Test.php']], ['src/Deep/BTest.php']];
        yield 'mask of directories' => [['include' => ['*/A.php']], ['lib/A.php', 'src/A.php']];
        yield 'other extensions' => [['include' => ['src/*.inc']], ['src/Deep/legacy.inc']];
        yield 'exclusion' => [['include' => ['src/*', 'lib'], 'exclude' => ['src/Deep/*', 'lib/A.php']], ['src/.hidden.php', 'src/A.php']];
        yield 'former names' => [['whitelist' => ['include' => ['src/*'], 'exclude' => ['src/Deep']]], ['src/.hidden.php', 'src/A.php']];
        yield 'missing' => [['include' => ['missing/*', 'src/Missing.php']], []];
        yield 'everything but libraries and tests' => [[], ['lib/A.php', 'src/.hidden.php', 'src/A.php', 'src/Deep/B.php', 'src/Deep/BTest.php']];
        yield 'only an exclusion' => [['exclude' => ['src/*']], ['lib/A.php']];
        yield 'excluded directories in the middle' => [['include' => ['*'], 'exclude' => ['*/acme', 'src/*/B.php', '*/Test.php']], ['lib/A.php', 'src/.hidden.php', 'src/A.php', 'src/Deep/BTest.php', 'tests/ATest.php']];
    }

    #[DataProvider('patterns')]
    public function testSelectsFiles(array $coverage, array $expected): void
    {
        self::assertSame($expected, self::slashes($this->select($coverage)));
    }

    public function testCachesTheAnalysisWhereNobodyElseCanWrite(): void
    {
        $coverage = new CodeCoverage($this->createStub(Driver::class), new Files());
        Filter::setup($coverage);
        self::assertDirectoryExists($coverage->cacheDirectory());
        PHP_OS_FAMILY === 'Windows' || self::assertSame(0, fileperms($coverage->cacheDirectory()) & 0o022);
    }

    #[TestWith(['include'])]
    #[TestWith(['exclude'])]
    public function testNeedsLists(string $key): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage("`coverage: $key:` should be an array");
        $this->select([$key => 'src/*']);
    }
}

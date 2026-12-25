<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Configuration;
use Codeception\Exception\ContentNotFound;
use Codeception\Snapshot;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\UnitTestCase;

final class SnapshotTest extends UnitTestCase
{
    protected function setUp(): void
    {
        $this->write('codeception.yml', 'paths: {data: data}');
        Configuration::config($this->directory());
    }

    protected function tearDown(): void
    {
        Configuration::config(dirname(__DIR__, 2));
        parent::tearDown();
    }

    private function file(string $name = 'Tests.Unit.PricesSnapshot.json'): string
    {
        return "{$this->directory()}/data/$name";
    }

    public function testSavesAndCompares(): void
    {
        new PricesSnapshot(['tea' => 5, 'url' => 'a/ü'])->assert();
        self::assertStringEqualsFile($this->file(), "{\n    \"tea\": 5,\n    \"url\": \"a/ü\"\n}");
        new PricesSnapshot(['tea' => 5, 'url' => 'a/ü'])->assert();
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage("Snapshot doesn't match real data");
        new PricesSnapshot(['tea' => 6])->assert();
    }

    public function testKeepsTypesOfNumbers(): void
    {
        new PricesSnapshot([1.0, 1])->assert();
        new PricesSnapshot([1.0, 1])->assert();
    }

    #[TestWith([PricesSnapshot::class])]
    #[TestWith([LooseSnapshot::class])]
    public function testComparesObjectsTheWayTheyAreSaved(string $class): void
    {
        $data = static fn(int $price) => [(object) ['tea' => (object) ['price' => $price], 'sizes' => [1.0, 2]]];
        new $class($data(5))->assert();
        new $class($data(5))->assert();
        $this->expectException(AssertionFailedError::class);
        new $class($data(6))->assert();
    }

    public function testNoticesWhatIsNotSaved(): void
    {
        new PricesSnapshot([new \SplObjectStorage()])->assert();
        $this->expectException(AssertionFailedError::class);
        new PricesSnapshot([new \SplObjectStorage()])->assert();
    }

    public function testMayBeUpdated(): void
    {
        new PricesSnapshot(['old'])->assert();
        $snapshot = new PricesSnapshot(['new']);
        $snapshot->shouldRefreshSnapshot();
        $snapshot->assert();
        self::assertSame(['new'], json_decode(file_get_contents($this->file())));
    }

    public function testShowsTheDifference(): void
    {
        new PricesSnapshot(['old'])->assert();
        $snapshot = new PricesSnapshot(['new']);
        $snapshot->shouldShowDiffOnFail();
        try {
            $snapshot->assert();
            self::fail('It should differ');
        } catch (\PHPUnit\Framework\ExpectationFailedException $e) {
            self::assertStringContainsString("-    0 => 'old',\n+    0 => 'new',", $e->getComparisonFailure()->getDiff());
        }
        self::assertSame(['old'], json_decode(file_get_contents($this->file())));
    }

    public function testKeepsText(): void
    {
        $snapshot = new PricesSnapshot("<p>\n");
        $snapshot->shouldSaveAsJson(false);
        $snapshot->setSnapshotFileExtension('html');
        $snapshot->assert();
        self::assertStringEqualsFile($this->file('Tests.Unit.PricesSnapshot.html'), "<p>\n");
        $snapshot->assert();
    }

    public function testAcceptsAnotherFile(): void
    {
        new PricesSnapshot(['a'], 'deep/prices.json')->assert();
        self::assertFileExists($this->file('deep/prices.json'));
    }

    public function testRejectsNothing(): void
    {
        foreach ([[], ''] as $nothing) {
            try {
                new PricesSnapshot($nothing)->assert();
                self::fail('It should be rejected');
            } catch (ContentNotFound $e) {
                self::assertSame('Fetched snapshot is empty', $e->getMessage());
            }
        }
        $this->write('data/Tests.Unit.PricesSnapshot.json', '[]');
        $this->expectException(ContentNotFound::class);
        new PricesSnapshot(['a'])->assert();
    }
}

class PricesSnapshot extends Snapshot
{
    public function __construct(private readonly array|string $data, ?string $fileName = null)
    {
        $this->fileName = $fileName;
    }

    protected function fetchData(): array|string|false
    {
        return $this->data;
    }
}

final class LooseSnapshot extends PricesSnapshot
{
    protected function assertData(mixed $data): void
    {
        $this->assertEquals($this->dataSet, $data);
    }
}

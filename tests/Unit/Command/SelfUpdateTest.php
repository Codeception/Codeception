<?php

declare(strict_types=1);

namespace Tests\Unit\Command;

use Codeception\Codecept;
use Codeception\Command\SelfUpdate;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\UnitTestCase;

final class SelfUpdateTest extends UnitTestCase
{
    private const string URL = 'https://github.com/Codeception/Codeception/releases/download/6.99.0/codecept.phar';

    private function update(string $archive, string $version = '6.99.0', ?string $checksum = null, array $pending = []): string
    {
        $files = [
            'https://repo.packagist.org/p2/codeception/codeception.json' => json_encode(['packages' => ['codeception/codeception' => [
                ['version' => '7.0.0', 'require' => ['php' => '^8.4']],
                ...array_map(static fn(string $version) => ['version' => $version], $pending),
                ['version' => $version],
            ]]]),
            self::URL => 'new archive',
            self::URL . '.sha256' => ($checksum ?? hash('sha256', 'new archive')) . "  codecept.phar\n",
        ];
        $command = new class ($archive, $files) extends SelfUpdate {
            public function __construct(private readonly string $file, private readonly array $files)
            {
                parent::__construct('self-update');
            }

            protected function archive(): string
            {
                return $this->file;
            }

            protected function download(string $url): string
            {
                return $this->files[$url] ?? throw new \RuntimeException("$url was not expected", str_contains($url, '6.100.0') ? 404 : 0);
            }
        };
        $tester = new CommandTester($command);
        $tester->execute([]);
        return $tester->getDisplay();
    }

    public function testReplacesTheArchive(): void
    {
        $archive = $this->write('codecept.phar', 'old archive');
        chmod($archive, 0o755);
        $permissions = fileperms($archive);
        self::assertStringContainsString('has been updated to version 6.99.0', $this->update($archive));
        self::assertStringEqualsFile($archive, 'new archive');
        clearstatcache();
        self::assertSame($permissions, fileperms($archive));
        self::assertFileDoesNotExist("$archive.new");
    }

    public function testSkipsReleasesWhoseArchiveIsNotBuiltYet(): void
    {
        $archive = $this->write('codecept.phar', 'old archive');
        self::assertStringContainsString('has been updated to version 6.99.0', $this->update($archive, pending: ['6.100.0']));
    }

    public function testInstallsNoOlderReleaseWhenTheServerFails(): void
    {
        $this->expectExceptionMessage('6.101.0/codecept.phar.sha256 was not expected');
        $this->update($this->write('codecept.phar'), pending: ['6.101.0']);
    }

    public function testKeepsTheArchiveIfTheDownloadIsDamaged(): void
    {
        $archive = $this->write('codecept.phar', 'old archive');
        try {
            $this->update($archive, checksum: 'other');
            self::fail('The checksum should be verified');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('checksum', $e->getMessage());
        }
        self::assertStringEqualsFile($archive, 'old archive');
    }

    public function testLeavesOtherInstallationsToComposer(): void
    {
        self::assertStringContainsString('composer update codeception/codeception', $this->update(''));
    }

    #[TestWith([Codecept::VERSION])]
    #[TestWith(['5.99.0'])]
    #[TestWith(['dev-main'])]
    public function testIsUpToDate(string $version): void
    {
        $archive = $this->write('codecept.phar', 'old archive');
        self::assertStringContainsString('up to date', $this->update($archive, $version));
        self::assertStringEqualsFile($archive, 'old archive');
    }
}

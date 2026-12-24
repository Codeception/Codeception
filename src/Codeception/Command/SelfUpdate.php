<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Codecept;
use Codeception\Internal\Command;
use Codeception\Lib\SelfUpdate\GithubReleaseStrategy;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Updates the phar archive to the latest release of the same major version from GitHub:
 * https://github.com/Codeception/Codeception/releases
 *
 * * `php codecept.phar self-update`
 *
 * @author Franck Cassedanne <franck@cassedanne.com>
 */
class SelfUpdate extends Command
{
    private const string PACKAGE = 'codeception/codeception';

    private const string METADATA = 'https://repo.packagist.org/p2/' . self::PACKAGE . '.json';

    private const string DOWNLOAD = 'https://github.com/Codeception/Codeception/releases/download/%s/codecept.phar';

    private const int NOT_FOUND = 404;

    protected const string DESCRIPTION = 'Updates the phar archive to the latest release; tells about it if Composer installed the framework';

    protected function configure(): void
    {
        parent::configure();
        $this->setAliases(['selfupdate']);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $releases = json_decode($this->download(self::METADATA), true, flags: JSON_THROW_ON_ERROR)['packages'][self::PACKAGE] ?? [];
        $versions = GithubReleaseStrategy::findUpdates(GithubReleaseStrategy::expandMinified($releases), Codecept::VERSION);
        $archive = $this->archive();
        if ($versions && $archive === '') {
            $output->writeln("Version $versions[0] is available, you have " . Codecept::VERSION . '. Install it with: composer update ' . self::PACKAGE);
            return self::SUCCESS;
        }
        $version = $this->update($archive, $versions);
        $output->writeln($version === null ? 'Version ' . Codecept::VERSION . ' is up to date' : "<info>$archive has been updated to version $version</info>");
        return self::SUCCESS;
    }

    /** @param string[] $versions */
    private function update(string $archive, array $versions): ?string
    {
        foreach ($versions as $version) {
            $url = sprintf(self::DOWNLOAD, $version);
            try {
                $checksum = $this->download("$url.sha256");
            } catch (\RuntimeException $e) {
                if ($e->getCode() === self::NOT_FOUND) { // the archive of a release is built some time after it
                    continue;
                }
                throw $e;
            }
            $this->replace($archive, $url, (string) strtok($checksum, " \n"));
            return $version;
        }
        return null;
    }

    private function replace(string $archive, string $url, string $checksum): void
    {
        $content = $this->download($url);
        if (hash('sha256', $content) !== $checksum) {
            throw new \RuntimeException("The checksum of $url doesn't match, nothing was changed");
        }
        $isWritten = is_writable($archive) && @file_put_contents("$archive.new", $content) !== false
            && chmod("$archive.new", fileperms($archive) & 0o777) && rename("$archive.new", $archive);
        $isWritten || throw new \RuntimeException("$archive can't be written");
    }

    protected function archive(): string
    {
        return \Phar::running(false);
    }

    protected function download(string $url): string
    {
        $content = @file_get_contents($url);
        if ($content === false) {
            preg_match_all('~^HTTP/\S+ (\d+)~m', implode("\n", http_get_last_response_headers() ?? []), $statuses);
            throw new \RuntimeException("Can't download $url", (int) end($statuses[1]));
        }
        return $content;
    }
}

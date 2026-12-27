<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Configuration;
use Codeception\Exception\ConfigurationException;
use Codeception\Exception\InvalidTestException;
use Codeception\Exception\TestParseException;
use Codeception\Internal\Files;
use Codeception\Internal\Terminated;
use Codeception\Test\Loader\ClaimsFiles;
use Codeception\Test\Loader\LoaderInterface;

class Loader
{
    private const array FORMATS = ['Cept.php', 'Cest.php', 'Test.php', '.feature'];

    /** @var array<int, LoaderInterface> */
    private array $formats = [];

    private readonly string $path;

    /** @param array{path?: string, formats?: array<class-string<LoaderInterface>>, gherkin?: array<string, mixed>} $suiteSettings */
    public function __construct(private readonly array $suiteSettings)
    {
        $path = (string) ($suiteSettings['path'] ?? '');
        $this->path = $path === '' ? '' : rtrim($path, '/\\') . DIRECTORY_SEPARATOR;
        if (isset($suiteSettings['gherkin']['contexts']['path'])) {
            $this->formatOf('.feature');
        }
        foreach (array_values($suiteSettings['formats'] ?? []) as $i => $class) {
            $this->formats[count(self::FORMATS) + $i] = new $class($suiteSettings);
        }
    }

    /** @return \Codeception\TestInterface[] */
    public function getTests(): array
    {
        ksort($this->formats);
        return array_merge(...array_map(static fn(LoaderInterface $format) => $format->getTests(), $this->formats));
    }

    public function loadTests(?string $path = null): void
    {
        if ($path === null || $path === '') {
            $this->loadDirectory($this->path);
            return;
        }
        $path = $this->locate($path);
        is_dir($path) ? $this->loadDirectory($path) : $this->loadFile($path);
    }

    public function loadTest(string $file): void
    {
        $this->loadFile($this->locate($file));
    }

    private function loadFile(string $file): void
    {
        $format = $this->formatOf($file)
            ?? throw new ConfigurationException("Test format of `$file` is not supported, its name must end with Cest.php, Test.php, Cept.php or .feature");
        try {
            $format->loadTests($file);
        } catch (Terminated | ConfigurationException | InvalidTestException | TestParseException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new TestParseException($file, '[' . $e::class . "] {$e->getMessage()}", previous: $e);
        }
    }

    private function formatOf(string $file): ?LoaderInterface
    {
        if ($claiming = array_find($this->formats, static fn(LoaderInterface $format) => $format instanceof ClaimsFiles && $format->claims($file))) {
            return $claiming;
        }
        foreach (self::FORMATS as $i => $ending) {
            if (str_ends_with($file, $ending)) {
                return $this->formats[$i] ??= match ($ending) {
                    'Cept.php' => new Loader\Cept(),
                    'Cest.php' => new Loader\Cest($this->suiteSettings),
                    'Test.php' => new Loader\Unit(),
                    '.feature' => new Loader\Gherkin($this->suiteSettings),
                };
            }
        }
        return array_find($this->formats, static fn(LoaderInterface $format) => preg_match($format->getPattern(), $file) === 1);
    }

    private function locate(string $path): string
    {
        foreach (codecept_is_path_absolute($path) ? [$path] : [$this->path . $path, $path] as $base) {
            if (is_dir($base)) {
                return (string) realpath($base);
            }
            foreach (['', '.php', 'Cest.php', 'Test.php', 'Cept.php', '.feature'] as $suffix) {
                if (is_file($base . $suffix)) {
                    return realpath(dirname($base)) . DIRECTORY_SEPARATOR . basename($base . $suffix); // a link has a name of its own
                }
            }
        }
        throw new ConfigurationException("File or path not found: $path");
    }

    private function loadDirectory(string $directory): void
    {
        is_dir($directory) || throw new ConfigurationException("Directory $directory of the suite does not exist");
        $isTest = fn(string $path) => array_any(self::FORMATS, static fn(string $ending) => str_ends_with($path, $ending)) || $this->formatOf($path) !== null;
        $foreign = [Configuration::projectDir() . 'vendor', Configuration::projectDir() . 'node_modules'];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS | \FilesystemIterator::CURRENT_AS_PATHNAME),
            static fn(string $path, string $key, \RecursiveDirectoryIterator $it) => basename($path)[0] !== '.' && ($it->hasChildren() ? !in_array($path, $foreign, true) && !Files::isLoop($path) : is_file($path) && $isTest($path)),
        ));
        $files = iterator_to_array($iterator, false);
        sort($files);
        array_map($this->loadFile(...), $files);
    }
}

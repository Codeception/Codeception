<?php

declare(strict_types=1);

namespace Tests\Support;

use Codeception\Configuration;
use Codeception\Lib\Di;
use Codeception\Lib\ModuleContainer;
use Codeception\Util\FileSystem;
use PHPUnit\Framework\TestCase;

abstract class UnitTestCase extends TestCase
{
    private ?string $directory = null;

    public static function setUpBeforeClass(): void
    {
        Configuration::config(dirname(__DIR__, 2));
    }

    protected function write(string $name, string $content = ''): string
    {
        $file = "{$this->directory()}/$name";
        is_dir(dirname($file)) || mkdir(dirname($file), 0o777, true);
        file_put_contents($file, $content);
        return $file;
    }

    protected function directory(): string
    {
        if ($this->directory === null) {
            $this->directory = Configuration::outputDir() . 'unit-' . bin2hex(random_bytes(6));
            mkdir($this->directory);
        }
        return $this->directory;
    }

    protected function tearDown(): void
    {
        $this->directory && FileSystem::deleteDir($this->directory);
        $this->directory = null;
    }

    /** Paths contain backslashes on Windows. */
    protected static function slashes(string|array $paths): string|array
    {
        return str_replace(DIRECTORY_SEPARATOR, '/', $paths);
    }

    protected static function container(array $modules = []): ModuleContainer
    {
        return new ModuleContainer(new Di(), ['modules' => $modules]);
    }
}

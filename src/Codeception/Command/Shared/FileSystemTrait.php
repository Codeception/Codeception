<?php

declare(strict_types=1);

namespace Codeception\Command\Shared;

use Codeception\Util\Shared\Namespaces;

trait FileSystemTrait
{
    use Namespaces;

    protected function createDirectoryFor(string $basePath, string $className = ''): string
    {
        $path = implode(DIRECTORY_SEPARATOR, [rtrim($basePath, '/\\'), ...$this->getNamespaces($className)]);
        is_dir($path) || @mkdir($path, 0777, true);
        return $path . DIRECTORY_SEPARATOR;
    }

    protected function completeSuffix(string $filename, string $suffix): string
    {
        return $this->removeSuffix($filename, $suffix) . "$suffix.php";
    }

    protected function removeSuffix(string $classname, string $suffix): string
    {
        $classname = preg_replace('~\.php$~', '', $classname);
        return $suffix !== '' && str_ends_with($classname, $suffix) ? substr($classname, 0, -strlen($suffix)) : $classname;
    }

    protected function createFile(string $filename, string $contents, bool $force = false, int $flags = 0): bool
    {
        if (file_exists($filename) && !$force) {
            return false;
        }
        $this->createDirectoryFor(dirname($filename));
        return file_put_contents($filename, $contents, $flags) !== false;
    }
}

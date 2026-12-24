<?php

declare(strict_types=1);

namespace Codeception\Util;

class FileSystem
{
    public static function doEmptyDir(string $path): void
    {
        foreach (new \FilesystemIterator($path) as $item) {
            if (in_array($item->getBasename(), ['.gitignore', '.gitkeep'], true)) {
                continue;
            }
            $file = $item->getPathname();
            if ($item->isLink() || !$item->isDir()) {
                self::deleteFile($file);
                continue;
            }
            self::doEmptyDir($file);
            new \FilesystemIterator($file)->valid() || rmdir($file);
        }
    }

    private static function deleteFile(string $file): bool
    {
        // Windows doesn't delete files that are read-only
        PHP_OS_FAMILY === 'Windows' && @chmod($file, 0666);
        return unlink($file);
    }

    public static function deleteDir(string $path): bool
    {
        if (is_link($path) || !is_dir($path)) {
            return !file_exists($path) && !is_link($path) || self::deleteFile($path);
        }
        foreach (new \FilesystemIterator($path) as $item) {
            self::deleteDir($item->getPathname());
        }
        return rmdir($path);
    }

    public static function copyDir(string $source, string $destination): void
    {
        if (!is_dir($source)) {
            return;
        }
        is_dir($destination) || mkdir($destination, 0777, true);
        foreach (new \FilesystemIterator($source) as $item) {
            $target = $destination . DIRECTORY_SEPARATOR . $item->getBasename();
            $item->isDir() ? self::copyDir($item->getPathname(), $target) : copy($item->getPathname(), $target);
        }
    }
}

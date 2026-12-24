<?php

declare(strict_types=1);

namespace Codeception\Util;

class FileSystem
{
    public static function doEmptyDir(string $path): void
    {
        foreach (new \FilesystemIterator($path) as $file => $item) {
            if (in_array(basename($file), ['.gitignore', '.gitkeep'], true)) {
                continue;
            }
            if (is_link($file) || !is_dir($file)) {
                self::deleteFile($file);
                continue;
            }
            self::doEmptyDir($file);
            new \FilesystemIterator($file)->valid() || rmdir($file);
        }
    }

    private static function deleteFile(string $file): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            if (is_link($file) && @rmdir($file)) { // links to directories are directories themselves
                return true;
            }
            @chmod($file, 0o666); // files that are read-only can't be deleted
        }
        return unlink($file);
    }

    public static function deleteDir(string $path): bool
    {
        if (is_link($path) || !is_dir($path)) {
            return (!file_exists($path) && !is_link($path)) || self::deleteFile($path);
        }
        foreach (new \FilesystemIterator($path) as $file => $item) {
            self::deleteDir($file);
        }
        return rmdir($path);
    }

    public static function copyDir(string $source, string $destination): void
    {
        if (!is_dir($source)) {
            return;
        }
        is_dir($destination) || mkdir($destination, 0o777, true);
        foreach (new \FilesystemIterator($source) as $file => $item) {
            $target = $destination . DIRECTORY_SEPARATOR . basename($file);
            is_dir($file) ? self::copyDir($file, $target) : copy($file, $target);
        }
    }
}

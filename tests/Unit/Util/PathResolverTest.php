<?php

declare(strict_types=1);

namespace Tests\Unit\Util;

use Codeception\Util\PathResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\UnitTestCase;

final class PathResolverTest extends UnitTestCase
{
    #[DataProvider('posix')]
    public function testMakesPosixPathsRelative(string $path, string $project, string $relative): void
    {
        self::assertSame($relative, PathResolver::getRelativeDir($path, $project, '/'));
        self::assertSame($relative, PathResolver::getRelativeDir($path, rtrim($project, '/') . '/', '/'));
    }

    public static function posix(): iterable
    {
        yield 'below the project' => ['/app/tests/a.php', '/app', 'tests/a.php'];
        yield 'the project itself' => ['/app', '/app', ''];
        yield 'sibling whose name starts alike' => ['/application/a.php', '/app', '../application/a.php'];
        yield 'above the project' => ['/srv/a.php', '/srv/app/sub', '../../a.php'];
        yield 'names differ in case' => ['/srv/App/a.php', '/srv/app', '../App/a.php'];
        yield 'directories keep their separator' => ['/srv/lib/', '/srv/app', '../lib/'];
        yield 'both relative' => ['srv/lib/a.php', 'srv/app', '../lib/a.php'];
        yield 'nothing in common' => ['Lib/a.php', 'app/sub', '../../Lib/a.php'];
        yield 'only the path is absolute' => ['/app/a.php', 'app', '/app/a.php'];
        yield 'only the project is absolute' => ['app/a.php', '/app', 'app/a.php'];
    }

    #[DataProvider('windows')]
    public function testMakesWindowsPathsRelative(string $path, string $project, string $relative): void
    {
        self::assertSame($relative, PathResolver::getRelativeDir($path, $project, '\\'));
        self::assertSame($relative, PathResolver::getRelativeDir($path, rtrim($project, '\\') . '\\', '\\'));
    }

    public static function windows(): iterable
    {
        yield 'below the project' => ['C:\app\tests\a.php', 'C:\app', 'tests\a.php'];
        yield 'case makes no difference' => ['c:\APP\lib\a.php', 'C:\app\sub', '..\lib\a.php'];
        yield 'relative to the current directory of a drive' => ['E:app\lib\\', 'e:app\sub', '..\lib\\'];
        yield 'without drives' => ['\srv\lib\a.php', '\srv\app', '..\lib\a.php'];
        yield 'without drives, only the path is absolute' => ['\srv\a.php', 'srv\app', '\srv\a.php'];
        yield 'without drives, only the project is absolute' => ['srv\a.php', '\srv\app', 'srv\a.php'];
        yield 'mixed slashes' => ['C:\app/tests\a/b.php', 'C:/app', 'tests\a\b.php'];
        yield 'another drive' => ['D:\app\a.php', 'C:\app', 'D:\app\a.php'];
        yield 'only the path has a drive' => ['C:\app\a.php', '\app', 'C:\app\a.php'];
        yield 'only the project has a drive' => ['\app\a.php', 'C:\app', '\app\a.php'];
        yield 'same drive, only the path is absolute' => ['C:\app\a.php', 'C:app', '\app\a.php'];
        yield 'same drive, only the project is absolute' => ['C:app\a.php', 'C:\app', 'app\a.php'];
    }

    #[TestWith(['/app/a.php', true])]
    #[TestWith(['a.php', false])]
    #[TestWith(['./a.php', false])]
    public function testTellsAbsolutePaths(string $path, bool $isAbsolute): void
    {
        self::assertSame($isAbsolute, PathResolver::isPathAbsolute($path));
        self::assertSame($isAbsolute ? $path : codecept_root_dir($path), codecept_absolute_path($path));
    }
}

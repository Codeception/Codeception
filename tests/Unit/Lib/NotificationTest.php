<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use Codeception\Lib\Notification;
use Tests\Support\UnitTestCase;

final class NotificationTest extends UnitTestCase
{
    public function testCollectsMessages(): void
    {
        Notification::all();
        Notification::deprecate('old', 'a.php:1');
        Notification::deprecate('old', 'a.php:1');
        Notification::deprecate('old');
        Notification::warning('strange', 'b.php:2');
        self::assertSame(['2x DEPRECATION: old a.php:1', 'DEPRECATION: old', 'WARNING: strange b.php:2'], Notification::all());
        self::assertSame([], Notification::all());
    }
}

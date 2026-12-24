<?php

declare(strict_types=1);

namespace Tests\Unit\Subscriber;

use Codeception\Event\SuiteEvent;
use Codeception\Exception\ConfigurationException;
use Codeception\Exception\Deprecation;
use Codeception\Exception\Error;
use Codeception\Exception\Notice;
use Codeception\Exception\Warning;
use Codeception\Lib\Notification;
use Codeception\Subscriber\ErrorHandler;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\UnitTestCase;

final class ErrorHandlerTest extends UnitTestCase
{
    private static function handling(array $settings, callable $code): mixed
    {
        Notification::all();
        $level = error_reporting();
        $event = new SuiteEvent(null, $settings);
        $handler = new ErrorHandler();
        $handler->handle($event);
        try {
            return $code();
        } finally {
            $handler->onFinish($event);
            self::assertSame($level, error_reporting(), 'The former level should be restored');
        }
    }

    #[TestWith([E_USER_WARNING, Warning::class])]
    #[TestWith([E_USER_NOTICE, Notice::class])]
    public function testThrowsErrors(int $level, string $class): void
    {
        try {
            self::handling([], static fn() => trigger_error('broken', $level));
            self::fail("$class should have been thrown");
        } catch (Error $e) {
            self::assertSame([$class, 'broken at ' . __FILE__ . ":{$e->getLine()}", $level], [$e::class, $e->getMessage(), $e->getSeverity()]);
            self::assertSame(__FILE__, $e->getFile());
        }
    }

    public function testReportsDeprecations(): void
    {
        self::handling([], static fn() => trigger_error('old', E_USER_DEPRECATED));
        [$message] = Notification::all();
        self::assertMatchesRegularExpression('~^DEPRECATION: old .*ErrorHandlerTest\.php:\d+$~', $message);
        self::handling([], static fn() => @trigger_error('silenced', E_USER_DEPRECATED));
        self::assertStringContainsString('silenced', Notification::all()[0]);
    }

    public function testMayThrowDeprecations(): void
    {
        $this->expectException(Deprecation::class);
        self::handling(['convert_deprecations_to_exceptions' => true], static fn() => trigger_error('old', E_USER_DEPRECATED));
    }

    public function testRespectsSilencedErrors(): void
    {
        self::assertFalse(self::handling([], static fn() => @file_get_contents('/missing')));
    }

    #[TestWith(['E_ALL & ~E_USER_WARNING'])]
    #[TestWith(['E_ALL ^ E_USER_WARNING'])]
    #[TestWith(['E_ERROR | E_STRICT'])]
    #[TestWith([E_ERROR])]
    #[TestWith(['1'])]
    public function testIgnoresOtherLevels(string|int $setting): void
    {
        set_error_handler(static fn() => true);
        try {
            self::assertTrue(self::handling(['error_level' => $setting], static fn() => trigger_error('ignored', E_USER_WARNING)));
            self::handling(['error_level' => 'E_ERROR'], static fn() => trigger_error('ignored', E_USER_DEPRECATED));
        } finally {
            restore_error_handler();
        }
        self::assertSame([], Notification::all());
    }

    #[TestWith(['phpinfo()'])]
    #[TestWith(['E_ALL; exit'])]
    public function testRejectsCodeInTheSetting(string $setting): void
    {
        $this->expectException(ConfigurationException::class);
        self::handling(['error_level' => $setting], static fn() => null);
    }
}

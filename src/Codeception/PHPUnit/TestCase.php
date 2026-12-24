<?php

declare(strict_types=1);

namespace Codeception\PHPUnit;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    #[Before(PHP_INT_MAX)]
    protected function _codeceptSetUp(): void
    {
        $this->_setUp();
    }

    #[After(PHP_INT_MIN)]
    protected function _codeceptTearDown(): void
    {
        $this->_tearDown();
    }

    public static function setUpBeforeClass(): void
    {
        static::_setUpBeforeClass();
    }

    public static function tearDownAfterClass(): void
    {
        static::_tearDownAfterClass();
    }

    protected function _setUp()
    {
    }

    protected function _tearDown()
    {
    }

    protected static function _setUpBeforeClass()
    {
    }

    protected static function _tearDownAfterClass()
    {
    }

    public function expectExceptionMessageRegExp(string $regularExpression): void
    {
        $this->expectExceptionMessageMatches($regularExpression);
    }

    public static function assertRegExp(string $pattern, string $string, string $message = ''): void
    {
        self::assertMatchesRegularExpression($pattern, $string, $message);
    }

    public static function assertNotRegExp(string $pattern, string $string, string $message = ''): void
    {
        self::assertDoesNotMatchRegularExpression($pattern, $string, $message);
    }

    public static function assertFileNotExists(string $filename, string $message = ''): void
    {
        self::assertFileDoesNotExist($filename, $message);
    }
}

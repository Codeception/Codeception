<?php

namespace Support\Helper;

class Site extends \Codeception\Module implements \Codeception\Lib\Interfaces\ScreenshotSaver
{
    public function _saveScreenshot(string $filename)
    {
        file_put_contents($filename, 'picture');
    }

    public function clickOther(): void
    {
    }

    private int $attempts = 0;

    public function seeTitle(string $title): void
    {
        $this->assertSame('Home', $title);
    }

    public function grabSetting(): \UnitEnum|array|string|null
    {
        return 'value';
    }

    public function grabStatus(): \PHPUnit\Framework\TestStatus\TestStatus
    {
        return \PHPUnit\Framework\TestStatus\TestStatus::success();
    }

    public function grabDate(): \DateTimeInterface
    {
        return new \DateTimeImmutable();
    }

    public function clickSlowButton(int $attempts): int
    {
        return ++$this->attempts >= $attempts ? $this->attempts : throw new \RuntimeException("Not ready after $this->attempts attempts");
    }
}

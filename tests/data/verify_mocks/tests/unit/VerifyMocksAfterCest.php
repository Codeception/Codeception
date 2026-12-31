<?php

use Codeception\Stub;
use Codeception\Stub\Expected;

class VerifyMocksAfterCest
{
    private VerifyMocksDummy $mock;

    public function _before(): void
    {
        $this->mock = Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked'), 'other' => 'stubbed']);
    }

    public function _after(): void
    {
        // verification runs before this hook and must keep the mock configured
        if ($this->mock->other() !== 'stubbed') {
            throw new RuntimeException('mock lost its configuration');
        }
    }

    public function cestMetUsedInAfter(UnitTester $I): void
    {
        $this->mock->call();
    }
}

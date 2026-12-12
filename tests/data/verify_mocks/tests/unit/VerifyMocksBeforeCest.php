<?php

use Codeception\Stub;
use Codeception\Stub\Expected;

class VerifyMocksBeforeCest
{
    private VerifyMocksDummy $mock;

    public function _before(): void
    {
        $this->mock = Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);
    }

    public function cestUnmetFromBefore(UnitTester $I): void
    {
    }

    public function cestMetFromBefore(UnitTester $I): void
    {
        $this->mock->call();
    }
}

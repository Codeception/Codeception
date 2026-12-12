<?php

use Codeception\Stub;
use Codeception\Stub\Expected;
use Codeception\Test\Unit;

class VerifyMocksSetUpTest extends Unit
{
    protected UnitTester $tester;

    private VerifyMocksDummy $mock;

    protected function _before(): void
    {
        $this->mock = Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);
    }

    public function testUnitUnmetFromSetUp(): void
    {
    }

    public function testUnitMetFromSetUp(): void
    {
        $this->mock->call();
    }
}

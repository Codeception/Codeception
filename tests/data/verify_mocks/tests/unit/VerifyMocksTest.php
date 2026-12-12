<?php

use Codeception\Stub;
use Codeception\Stub\Expected;
use Codeception\Test\Unit;

class VerifyMocksTest extends Unit
{
    protected UnitTester $tester;

    public function testUnitUnmet(): void
    {
        Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);
    }

    public function testUnitMet(): void
    {
        $mock = Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);
        $mock->call();
    }

    public function testUnitMetReportedTwice(): void
    {
        // 'other' has to be stubbed here, Stub::update() can only configure methods of the partial mock
        $mock = Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked'), 'other' => 'stubbed']);
        // the mock is reported a second time, but must only be verified once
        Stub::update($mock, ['other' => Expected::never()]);
        $mock->call();
    }

    public function testUnitPureStub(): void
    {
        Stub::make(VerifyMocksDummy::class, ['call' => 'stubbed']);
    }

    public function testUnitThrows(): void
    {
        Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);
        throw new RuntimeException('original unit error');
    }

    public function testUnitThisMakeMet(): void
    {
        // registered with $this, so it's verified by PHPUnit and not reported to the listener
        $mock = $this->make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);
        $mock->call();
    }

    public function testUnitThisMakeUnmet(): void
    {
        $this->make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);
    }
}

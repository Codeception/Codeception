<?php

use Codeception\Stub;
use Codeception\Stub\Expected;

class VerifyMocksCest
{
    public function _failed(UnitTester $I): void
    {
        echo "\n[_failed hook of VerifyMocksCest]\n";
    }

    public function cestUnmet(UnitTester $I): void
    {
        Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);
    }

    public function cestMet(UnitTester $I): void
    {
        $mock = Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);
        $mock->call();
    }

    public function cestMetReportedTwice(UnitTester $I): void
    {
        // 'other' has to be stubbed here, Stub::update() can only configure methods of the partial mock
        $mock = Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked'), 'other' => 'stubbed']);
        // the mock is reported a second time, but must only be verified once
        Stub::update($mock, ['other' => Expected::never()]);
        $mock->call();
    }

    public function cestPureStub(UnitTester $I): void
    {
        Stub::make(VerifyMocksDummy::class, ['call' => 'stubbed']);
    }

    public function cestThrows(UnitTester $I): void
    {
        Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);
        throw new RuntimeException('original cest error');
    }
}

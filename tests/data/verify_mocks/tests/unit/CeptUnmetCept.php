<?php

use Codeception\Stub;
use Codeception\Stub\Expected;

$I = new UnitTester($scenario);
$I->wantTo('leave a mock expectation unmet');
Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);

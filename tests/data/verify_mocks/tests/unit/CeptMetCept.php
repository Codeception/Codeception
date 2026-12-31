<?php

use Codeception\Stub;
use Codeception\Stub\Expected;

$I = new UnitTester($scenario);
$I->wantTo('meet a mock expectation');
$mock = Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);
$mock->call();

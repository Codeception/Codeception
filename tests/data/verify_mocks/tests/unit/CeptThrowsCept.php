<?php

use Codeception\Stub;
use Codeception\Stub\Expected;

$I = new UnitTester($scenario);
$I->wantTo('throw before the mock is called');
Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);
throw new RuntimeException('original cept error');

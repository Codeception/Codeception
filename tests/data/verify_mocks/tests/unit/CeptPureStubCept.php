<?php

use Codeception\Stub;

$I = new UnitTester($scenario);
$I->wantTo('use a stub without expectations');
Stub::make(VerifyMocksDummy::class, ['call' => 'stubbed']);

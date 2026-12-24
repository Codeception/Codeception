<?php

use Codeception\Attribute\Env;
use Codeception\Scenario;
use Support\UnitTester;

class EnvironmentCest
{
    #[Env('staging')]
    public function runsInStaging(UnitTester $I, Scenario $scenario): void
    {
        $I->assertSame('staging', $scenario->current('env'));
    }
}

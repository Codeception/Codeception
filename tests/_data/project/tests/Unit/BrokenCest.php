<?php

use Codeception\Attribute\Depends;
use Codeception\Attribute\Group;
use Codeception\Attribute\Incomplete;
use Codeception\Attribute\Skip;
use Support\UnitTester;

class BrokenCest
{
    #[Group('broken')]
    public function fails(UnitTester $I): void
    {
        $I->assertSame(4, new Calculator()->add(1, 2));
    }

    public function breaks(): void
    {
        throw new LogicException('Broken');
    }

    #[Depends('fails')]
    public function dependsOnFailure(UnitTester $I): void
    {
        $I->assertTrue(true);
    }

    #[Skip('Later')]
    public function isSkipped(): void
    {
    }

    #[Incomplete('In progress')]
    public function isIncomplete(): void
    {
    }

    #[Group('fast')]
    public function passes(UnitTester $I): void
    {
        $I->assertTrue(true);
    }

    protected function helper(): void
    {
    }

    public function comparesNothing(): void
    {
    }
}

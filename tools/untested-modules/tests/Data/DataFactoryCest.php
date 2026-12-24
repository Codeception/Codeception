<?php

declare(strict_types=1);

namespace Tests\Data;

use Tests\Support\DataTester;
use Tests\Support\User;

final class DataFactoryCest
{
    public function createsRecords(DataTester $I): void
    {
        $user = $I->have(User::class);
        $I->assertStringContainsString('@', $user->email);
        $I->seeInRepository(User::class, ['id' => $user->id, 'active' => false]);

        $I->haveMultiple(User::class, 3, ['active' => true]);
        $I->assertCount(3, $I->grabEntitiesFromRepository(User::class, ['active' => true]));
    }

    public function deletesRecordsAfterATest(DataTester $I): void
    {
        $I->assertCount(0, $I->grabEntitiesFromRepository(User::class));
    }

    public function makesObjectsWithoutSavingThem(DataTester $I): void
    {
        $user = $I->make(User::class, ['email' => 'miles@davis.com']);
        $I->assertSame('miles@davis.com', $user->email);
        $I->dontSeeInRepository(User::class, ['email' => 'miles@davis.com']);
    }
}

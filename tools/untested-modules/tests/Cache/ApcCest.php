<?php

declare(strict_types=1);

namespace Tests\Cache;

use PHPUnit\Framework\AssertionFailedError;
use Tests\Support\CacheTester;

final class ApcCest
{
    public function storesValues(CacheTester $I): void
    {
        $I->dontSeeInApc('user');
        $I->assertSame('user', $I->haveInApc('user', ['name' => 'Miles']));
        $I->seeInApc('user');
        $I->seeInApc('user', ['name' => 'Miles']);
        $I->assertSame(['name' => 'Miles'], $I->grabValueFromApc('user'));
    }

    public function startsEmpty(CacheTester $I): void
    {
        $I->dontSeeInApc('user');
    }

    public function forgetsValues(CacheTester $I): void
    {
        $I->haveInApc('user', 'Miles');
        $I->flushApc();
        $I->dontSeeInApc('user');
    }

    public function failsWhenValuesAreMissing(CacheTester $I): void
    {
        $I->expectThrowable(AssertionFailedError::class, static fn() => $I->seeInApc('nobody'));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Cache;

use PHPUnit\Framework\AssertionFailedError;
use Tests\Support\CacheTester;

final class MemcacheCest
{
    public function storesValues(CacheTester $I): void
    {
        $I->dontSeeInMemcached('user');
        $I->haveInMemcached('user', ['name' => 'Miles']);
        $I->seeInMemcached('user');
        $I->seeInMemcached('user', ['name' => 'Miles']);
        $I->assertSame(['name' => 'Miles'], $I->grabValueFromMemcached('user'));
    }

    public function startsEmpty(CacheTester $I): void
    {
        $I->dontSeeInMemcached('user');
    }

    public function forgetsValues(CacheTester $I): void
    {
        $I->haveInMemcached('user', 'Miles');
        $I->clearMemcache();
        $I->dontSeeInMemcached('user');
    }

    public function failsWhenValuesAreMissing(CacheTester $I): void
    {
        $I->expectThrowable(AssertionFailedError::class, static fn() => $I->seeInMemcached('nobody'));
    }
}

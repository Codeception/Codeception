<?php

declare(strict_types=1);

namespace Codeception\Test\ShardDependencies;

use Codeception\Attribute\Depends;
use Tests\Support\CodeTester;

final class ProfileCest
{
    #[Depends(LoginCest::class . ':login')]
    public function editProfile(CodeTester $I): void
    {
    }

    #[Depends('NotExistingCest:test')]
    public function viewProfile(CodeTester $I): void
    {
    }
}

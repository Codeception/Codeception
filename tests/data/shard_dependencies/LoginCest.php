<?php

declare(strict_types=1);

namespace Codeception\Test\ShardDependencies;

use Codeception\Attribute\Depends;
use Codeception\Attribute\ExampleRow;
use Tests\Support\CodeTester;

final class LoginCest
{
    public function register(CodeTester $I): void
    {
    }

    #[Depends('register')]
    #[ExampleRow('user')]
    #[ExampleRow('admin')]
    public function login(CodeTester $I): void
    {
    }

    public function independent(CodeTester $I): void
    {
    }
}

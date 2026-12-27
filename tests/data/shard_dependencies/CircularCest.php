<?php

declare(strict_types=1);

namespace Codeception\Test\ShardDependencies;

use Codeception\Attribute\Depends;
use Tests\Support\CodeTester;

final class CircularCest
{
    #[Depends('second')]
    public function first(CodeTester $I): void
    {
    }

    #[Depends('first')]
    public function second(CodeTester $I): void
    {
    }
}

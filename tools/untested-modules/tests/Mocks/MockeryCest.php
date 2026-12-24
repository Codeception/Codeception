<?php

declare(strict_types=1);

namespace Tests\Mocks;

use Codeception\Attribute\Group;
use Tests\Support\MocksTester;

final class MockeryCest
{
    public function meetsExpectations(MocksTester $I): void
    {
        $mock = \Mockery::mock(\Countable::class);
        $mock->shouldReceive('count')->once()->andReturn(3);
        $I->assertCount(3, $mock);
    }

    #[Group('unmet')]
    public function missesExpectations(): void
    {
        \Mockery::mock(\Countable::class)->shouldReceive('count')->once();
    }
}

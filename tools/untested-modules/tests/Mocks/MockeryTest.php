<?php

declare(strict_types=1);

namespace Tests\Mocks;

use Codeception\Attribute\Group;

final class MockeryTest extends \Codeception\MockeryModule\Test
{
    public function testMeetsExpectations(): void
    {
        $mock = \Mockery::mock(\Countable::class);
        $mock->shouldReceive('count')->once()->andReturn(3);
        self::assertCount(3, $mock);
    }

    #[Group('unmet')]
    public function testMissesExpectations(): void
    {
        \Mockery::mock(\Countable::class)->shouldReceive('count')->once();
    }
}

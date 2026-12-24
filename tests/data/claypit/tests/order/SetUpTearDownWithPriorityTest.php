<?php

declare(strict_types=1);

namespace Order;

use Codeception\Module\OrderHelper;
use Codeception\Test\Unit;
use OrderGuy;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

/**
 * Fixture for OrderCest to verify TestCaseHooks runs _inject() / _before() before high-priority
 * #[Before(100)] hooks and _after() after low-priority #[After(-100)] hooks on PHPUnit 11+.
 */
final class SetUpTearDownWithPriorityTest extends Unit
{
    protected OrderGuy $tester;

    private OrderHelper $helper;

    protected function _inject(OrderHelper $helper): void
    {
        $this->helper = $helper;
        OrderHelper::appendToFile('i');
    }

    protected function _before(): void
    {
        OrderHelper::appendToFile('b');
    }

    // Protected so Codeception's Unit loader skips inspecting these attributes during TestLoaderTest on PHPUnit 10
    #[Before(100)]
    protected function beforeHigh(): void
    {
        $this->tester->writeToFile('<');
    }

    protected function setUp(): void
    {
        $this->assertInstanceOf(OrderHelper::class, $this->helper);
        $this->tester->writeToFile('s');
    }

    public function testLifecycle(): void
    {
        $this->tester->writeToFile('T');
    }

    protected function tearDown(): void
    {
        OrderHelper::appendToFile('t');
    }

    #[After(-100)]
    protected function afterLow(): void
    {
        OrderHelper::appendToFile('>');
    }

    protected function _after(): void
    {
        OrderHelper::appendToFile('a');
    }
}

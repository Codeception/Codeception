<?php

declare(strict_types=1);

use Codeception\ResultAggregator;
use Codeception\Stub;
use Codeception\Stub\Expected;
use Codeception\Test\Metadata;
use Codeception\Test\Test;
use Codeception\Test\Unit;
use PHPUnit\Framework\ExpectationFailedException;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class MockVerifierTest extends Unit
{
    protected function _before(): void
    {
        if (!method_exists(Stub::class, 'setMockListener')) {
            $this->markTestSkipped('codeception/stub does not support mock listeners');
        }
    }

    protected function _after(): void
    {
        Stub::setMockListener(null);
    }

    public function testUnmetExpectationFailsTheTest(): void
    {
        $result = $this->runTestDouble(true, function (): void {
            Stub::make(MockVerifierDummy::class, ['call' => Expected::once()]);
        });

        $this->assertCount(1, $result->failures());
        $this->assertInstanceOf(ExpectationFailedException::class, $result->failures()[0]->getFail());
        $this->assertNull($this->currentListener());
    }

    public function testUnmetExpectationPassesWhenDisabled(): void
    {
        $listenerDuringTest = false;
        $result = $this->runTestDouble(false, function () use (&$listenerDuringTest): void {
            $listenerDuringTest = $this->currentListener();
            Stub::make(MockVerifierDummy::class, ['call' => Expected::once()]);
        });

        $this->assertNull($listenerDuringTest);
        $this->assertSame(0, $result->failureCount());
        $this->assertSame(1, $result->successfulCount());
    }

    public function testDisabledTestDoesNotClearForeignListener(): void
    {
        $listener = static function (): void {
        };
        Stub::setMockListener($listener);

        $this->runTestDouble(false, static function (): void {
        });

        $this->assertSame($listener, $this->currentListener());
    }

    public function testMetExpectationCountsOneAssertion(): void
    {
        $test = null;
        $result = $this->runTestDouble(true, function (): void {
            $mock = Stub::make(MockVerifierDummy::class, ['call' => Expected::once('mocked'), 'other' => 'stubbed']);
            Stub::update($mock, ['other' => Expected::never()]);
            $mock->call();
        }, $test);

        $this->assertSame(1, $result->successfulCount());
        $this->assertSame(1, $test->numberOfAssertionsPerformed());
    }

    public function testPureStubDoesNotCountAssertions(): void
    {
        $test = null;
        $result = $this->runTestDouble(true, function (): void {
            Stub::make(MockVerifierDummy::class, ['call' => 'stubbed']);
        }, $test);

        $this->assertSame(1, $result->successfulCount());
        $this->assertSame(0, $test->numberOfAssertionsPerformed());
    }

    public function testVerificationIsSkippedIfTheTestThrows(): void
    {
        $result = $this->runTestDouble(true, function (): void {
            Stub::make(MockVerifierDummy::class, ['call' => Expected::once()]);
            throw new RuntimeException('original error');
        });

        $this->assertSame(0, $result->failureCount());
        $this->assertCount(1, $result->errors());
        $this->assertSame('original error', $result->errors()[0]->getFail()->getMessage());
        $this->assertNull($this->currentListener());
    }

    public function testListenerIsClearedIfTheTestIsSkipped(): void
    {
        $this->runTestDouble(true, function (): void {
            Stub::make(MockVerifierDummy::class, ['call' => Expected::once()]);
            $this->markTestSkipped('skipped');
        });

        $this->assertNull($this->currentListener());
    }

    public function testMocksCreatedBetweenTestsAreNotAttributedToThem(): void
    {
        $test = null;
        $result = $this->runTestDouble(true, function (): void {
        });
        $this->assertNull($this->currentListener());

        // created after the first and before the second test, never verified
        Stub::make(MockVerifierDummy::class, ['call' => Expected::once()]);

        $this->runTestDouble(true, function (): void {
        }, $test, $result);

        $this->assertSame(0, $result->failureCount());
        $this->assertSame(2, $result->successfulCount());
    }

    private function runTestDouble(
        bool $verifyMocks,
        Closure $body,
        ?Test &$test = null,
        ?ResultAggregator $result = null
    ): ResultAggregator {
        // anonymous, so the unit loader doesn't pick up its test() method as a test
        $test = new class ($body) extends Test {
            public function __construct(private readonly Closure $body)
            {
                $metadata = new Metadata();
                $metadata->setName('mockVerifierTestDouble');
                $metadata->setFilename(__FILE__);
                $this->setMetadata($metadata);
            }

            public function test(): void
            {
                ($this->body)();
                $this->verifyCollectedMocks();
            }

            public function toString(): string
            {
                return 'MockVerifierTestDouble';
            }

            public function getSignature(): string
            {
                return 'MockVerifierTestDouble';
            }
        };
        $test->setEventDispatcher(new EventDispatcher());
        $test->verifyMocks($verifyMocks);
        $result ??= new ResultAggregator();
        $test->realRun($result);
        return $result;
    }

    private function currentListener(): ?Closure
    {
        return (new ReflectionProperty(Stub::class, 'mockListener'))->getValue();
    }
}

class MockVerifierDummy
{
    public function call(): string
    {
        return 'original';
    }

    public function other(): string
    {
        return 'original';
    }
}

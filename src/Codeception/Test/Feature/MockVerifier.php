<?php

declare(strict_types=1);

namespace Codeception\Test\Feature;

use Codeception\Stub;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\MockObject\MockObject;
use SplObjectStorage;

use function method_exists;

/**
 * Verifies expectations of mocks created with `Codeception\Stub` (e.g. `Expected::once()`)
 * when `settings: verify_mocks: true` is enabled.
 */
trait MockVerifier
{
    private bool $verifyMocks = false;

    /**
     * Mocks of the current test, null if no listener is set.
     *
     * @var SplObjectStorage<MockObject, true>|null
     */
    private ?SplObjectStorage $collectedMocks = null;

    public function verifyMocks(bool $enabled): void
    {
        $this->verifyMocks = $enabled;
    }

    protected function mockVerifierStart(): void
    {
        if (!$this->verifyMocks || !method_exists(Stub::class, 'setMockListener')) {
            return;
        }
        $this->collectedMocks = new SplObjectStorage();
        Stub::setMockListener(function (MockObject $mock): void {
            if ($this->collectedMocks === null || isset($this->collectedMocks[$mock])) {
                return;
            }
            $this->collectedMocks[$mock] = true;
            $this->collectMock($mock);
        });
    }

    protected function mockVerifierEnd(): void
    {
        if ($this->collectedMocks === null) {
            return;
        }
        $this->collectedMocks = null;
        Stub::setMockListener(null);
    }

    /**
     * Called once per mock of the current test.
     */
    protected function collectMock(MockObject $mock): void
    {
    }

    /**
     * Has to be called inside `test()` right after the test body, so a failure is reported as a normal test failure.
     */
    protected function verifyCollectedMocks(): void
    {
        if ($this->collectedMocks === null) {
            return;
        }
        foreach ($this->collectedMocks as $mock) {
            // PHPUnit 12.5+ only verifies and counts mocks with an invocation count rule
            $hasExpectations = method_exists($mock, '__phpunit_hasInvocationCountRule')
                ? $mock->__phpunit_hasInvocationCountRule()
                : $mock->__phpunit_hasMatchers();
            if (!$hasExpectations) {
                continue;
            }
            // keep the configuration, the mock may still be used in after hooks
            $mock->__phpunit_verify(false);
            Assert::assertTrue(true);
        }
    }
}

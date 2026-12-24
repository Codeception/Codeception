<?php

declare(strict_types=1);

namespace Codeception\PHPUnit\Wrapper;

// PHPUnit 9 uses @before/@after docblock tags (kept out of PHPUnit 10+ traits to avoid deprecation warnings)
// and only discovers public hook methods.
trait TestCaseHooks
{
    /**
     * @before
     */
    public function _codeceptSetUp(): void
    {
        if (method_exists($this, '_setUp')) {
            $this->_setUp();
        }
    }

    /**
     * @after
     */
    public function _codeceptTearDown(): void
    {
        if (method_exists($this, '_tearDown')) {
            $this->_tearDown();
        }
    }
}

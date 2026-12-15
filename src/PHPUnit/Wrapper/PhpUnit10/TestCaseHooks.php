<?php

declare(strict_types=1);

namespace Codeception\PHPUnit\Wrapper;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

// PHPUnit 10 Before/After attributes have no constructor, so priority arguments cannot be passed;
// PHPUnit still runs parent-class Before hooks ahead of setUp() and After hooks after tearDown().
trait TestCaseHooks
{
    #[Before]
    public function _codeceptSetUp(): void
    {
        if (method_exists($this, '_setUp')) {
            $this->_setUp();
        }
    }

    #[After]
    public function _codeceptTearDown(): void
    {
        if (method_exists($this, '_tearDown')) {
            $this->_tearDown();
        }
    }
}

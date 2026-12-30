<?php

declare(strict_types=1);

namespace Codeception\Extension;

use Codeception\Test\Unit;

final class RunProcessTest extends Unit
{
    public function testSleepAcceptsFractionsOfASecond(): void
    {
        $extension = new RunProcess(['sleep' => 0.2], []);

        $start = microtime(true);
        $extension->runProcess();

        $this->assertGreaterThanOrEqual(0.2, microtime(true) - $start);
    }

    public function testSleepAcceptsNumericStrings(): void
    {
        $extension = new RunProcess(['sleep' => '0.1'], []);

        $start = microtime(true);
        $extension->runProcess();

        $this->assertGreaterThanOrEqual(0.1, microtime(true) - $start);
    }
}

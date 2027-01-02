<?php

declare(strict_types=1);

final class MemoryUsageCest
{
    public function allocateMemory(CodeGuy $I): void
    {
        $buffer = str_repeat('a', 60 * 1024 * 1024);
        $I->expect('allocated ' . strlen($buffer) . ' bytes');
        unset($buffer);
    }

    public function minimalMemory(CodeGuy $I): void
    {
        $I->expect('minimal memory used');
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Test\Interfaces;

interface Reported
{
    /** @return array<string, string> */
    public function getReportFields(): array;
}

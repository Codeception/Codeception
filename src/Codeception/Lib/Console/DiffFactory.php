<?php

declare(strict_types=1);

namespace Codeception\Lib\Console;

use SebastianBergmann\Comparator\ComparisonFailure;

class DiffFactory
{
    public function createDiff(ComparisonFailure $failure): ?string
    {
        $diff = preg_replace('~^\s*--- .*\n\+\+\+ .*\n~', '', $failure->getDiff());
        return $diff === '' ? null : $diff;
    }
}

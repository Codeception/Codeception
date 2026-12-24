<?php

declare(strict_types=1);

namespace Codeception\Lib\Console;

use SebastianBergmann\Comparator\ComparisonFailure;

class DiffFactory
{
    public function createDiff(ComparisonFailure $failure): ?string
    {
        $diff = preg_replace('~^\s*--- .*\n\+\+\+ .*\n~', '', self::diffOf($failure));
        return $diff === '' ? null : $diff;
    }

    /** The failure compares its values each time it's asked, but several reports print them. */
    public static function diffOf(ComparisonFailure $failure): string
    {
        static $diffs = new \WeakMap();
        return $diffs[$failure] ??= $failure->getDiff();
    }
}

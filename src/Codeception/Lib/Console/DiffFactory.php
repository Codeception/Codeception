<?php

declare(strict_types=1);

namespace Codeception\Lib\Console;

use SebastianBergmann\Comparator\ComparisonFailure;

class DiffFactory
{
    /** @var \WeakMap<ComparisonFailure, string>|null */
    private static ?\WeakMap $diffs = null;

    public function createDiff(ComparisonFailure $failure): ?string
    {
        $diff = preg_replace('~^\s*--- .*\n\+\+\+ .*\n~', '', self::diffOf($failure));
        return $diff === '' ? null : $diff;
    }

    /** The failure compares its values each time it's asked, but several reports print them. */
    public static function diffOf(ComparisonFailure $failure): string
    {
        self::$diffs ??= new \WeakMap();
        return self::$diffs[$failure] ??= $failure->getDiff();
    }
}

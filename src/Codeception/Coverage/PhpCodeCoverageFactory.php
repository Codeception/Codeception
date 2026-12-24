<?php

declare(strict_types=1);

namespace Codeception\Coverage;

use Codeception\Configuration;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Filter as PhpUnitFilter;

class PhpCodeCoverageFactory
{
    private static ?CodeCoverage $instance = null;

    public static function build(): CodeCoverage
    {
        return self::$instance ?? self::create(Configuration::config());
    }

    public static function create(array $config): CodeCoverage
    {
        $filter = new PhpUnitFilter();
        $selector = new Selector();
        $coverage = new CodeCoverage(($config['coverage']['path_coverage'] ?? false) ? $selector->forLineAndPathCoverage($filter) : $selector->forLineCoverage($filter), $filter);
        Filter::setup($coverage)->whiteList($config);
        return self::$instance = $coverage;
    }

    public static function clear(): void
    {
        self::$instance = null;
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Coverage\Subscriber;

class LocalServer
{
    public const string COVERAGE_HEADER = 'X-Codeception-CodeCoverage';
    public const string COVERAGE_HEADER_ERROR = 'X-Codeception-CodeCoverage-Error';
    public const string COVERAGE_HEADER_CONFIG = 'X-Codeception-CodeCoverage-Config';
    public const string COVERAGE_HEADER_SUITE = 'X-Codeception-CodeCoverage-Suite';
    public const string COVERAGE_COOKIE = 'CODECEPTION_CODECOVERAGE';
    public const string COVERAGE_COOKIE_ERROR = 'CODECEPTION_CODECOVERAGE_ERROR';
}

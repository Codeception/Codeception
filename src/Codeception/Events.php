<?php

declare(strict_types=1);

namespace Codeception;

final class Events
{
    public const string MODULE_INIT = 'module.init';
    public const string SUITE_INIT = 'suite.init';
    public const string SUITE_BEFORE = 'suite.before';
    public const string SUITE_AFTER = 'suite.after';
    public const string TEST_PARSED = 'test.parsed';

    public const string TEST_START = 'test.start';
    public const string TEST_BEFORE = 'test.before';
    public const string STEP_BEFORE = 'step.before';
    public const string STEP_AFTER = 'step.after';
    public const string STEP_FAIL = 'step.fail';
    public const string TEST_FAIL = 'test.fail';
    public const string TEST_ERROR = 'test.error';
    public const string TEST_INCOMPLETE = 'test.incomplete';
    public const string TEST_SKIPPED = 'test.skipped';
    public const string TEST_WARNING = 'test.warning';
    public const string TEST_USELESS = 'test.useless';
    public const string TEST_SUCCESS = 'test.success';
    public const string TEST_AFTER = 'test.after';
    public const string TEST_END = 'test.end';
    public const string TEST_FAIL_PRINT = 'test.fail.print';
    public const string RESULT_PRINT_AFTER = 'result.print.after';
}

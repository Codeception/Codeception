<?php

declare(strict_types=1);

namespace Codeception\Extension;

use Codeception\Event\FailEvent;
use Codeception\Event\PrintResultEvent;
use Codeception\Event\SuiteEvent;
use Codeception\Event\TestEvent;
use Codeception\Events;
use Codeception\Extension;
use Codeception\Lib\Interfaces\ConsolePrinter;
use Codeception\Subscriber\Console;

/**
 * DotReporter provides less verbose output for test execution.
 * Like PHPUnit printer it prints dots "." for successful tests and "F" for failures.
 *
 * ![](https://cloud.githubusercontent.com/assets/220264/26132800/4d23f336-3aab-11e7-81ba-2896a4c623d2.png)
 *
 * ```bash
 *  ..........
 *  ..........
 *  ..........
 *  ..........
 *  ..........
 *  ..........
 *  ..........
 *  ..........
 *
 * Time: 2.07 seconds, Memory: 20.00MB
 *
 * OK (80 tests, 124 assertions)
 * ```
 *
 *
 * Enable this reporter with `--ext` option
 *
 * ```
 * codecept run --ext DotReporter
 * ```
 *
 * Failures and Errors are printed by a standard Codeception reporter.
 * Use this extension as an example for building custom reporters.
 */
class DotReporter extends Extension implements ConsolePrinter
{
    private const int WIDTH = 70;

    public static array $events = [
        Events::TEST_SUCCESS => 'success',
        Events::TEST_FAIL => 'fail',
        Events::TEST_ERROR => 'error',
        Events::TEST_SKIPPED => 'skipped',
        Events::TEST_INCOMPLETE => 'incomplete',
        Events::TEST_USELESS => 'useless',
        Events::SUITE_BEFORE => 'start',
        Events::SUITE_AFTER => 'finish',
        Events::RESULT_PRINT_AFTER => 'printResult',
    ];

    private int $printed = 0;

    private ?Console $standardReporter = null;

    public function _initialize(): void
    {
        $this->standardReporter = new Console($this->options, $this->output);
    }

    public function success(TestEvent $event): void
    {
        $this->printChar('.');
    }

    public function fail(FailEvent $event): void
    {
        $this->printChar('<fail>F</fail>');
    }

    public function error(FailEvent $event): void
    {
        $this->printChar('<fail>E</fail>');
    }

    public function skipped(FailEvent $event): void
    {
        $this->printChar('<pending>S</pending>');
    }

    public function incomplete(FailEvent $event): void
    {
        $this->printChar('<pending>I</pending>');
    }

    public function useless(FailEvent $event): void
    {
        $this->printChar('<pending>U</pending>');
    }

    public function start(SuiteEvent $event): void
    {
        $this->printed = 0;
        $this->writeln('');
    }

    public function finish(SuiteEvent $event): void
    {
        $this->writeln('');
    }

    public function printResult(PrintResultEvent $event): void
    {
        $this->standardReporter->afterResult($event);
    }

    private function printChar(string $char): void
    {
        $this->printed && $this->printed % self::WIDTH === 0 && $this->writeln('');
        $this->printed++;
        $this->write($char);
    }
}

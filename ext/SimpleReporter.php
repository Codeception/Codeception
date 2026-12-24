<?php

declare(strict_types=1);

namespace Codeception\Extension;

use Codeception\Event\PrintResultEvent;
use Codeception\Event\SuiteEvent;
use Codeception\Event\TestEvent;
use Codeception\Events;
use Codeception\Extension;
use Codeception\Lib\Interfaces\ConsolePrinter;
use Codeception\Subscriber\Console;
use Codeception\Test\Descriptor;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * This extension demonstrates how you can implement console output of your own.
 * Recommended to be used for development purposes only.
 */
class SimpleReporter extends Extension implements ConsolePrinter
{
    public static array $events = [
        Events::SUITE_BEFORE => 'beforeSuite',
        Events::TEST_SUCCESS => 'success',
        Events::TEST_FAIL => 'fail',
        Events::TEST_ERROR => 'error',
        Events::TEST_INCOMPLETE => 'incomplete',
        Events::TEST_SKIPPED => 'skipped',
        Events::TEST_USELESS => 'useless',
        Events::RESULT_PRINT_AFTER => 'printResult',
    ];

    private Console $standardReporter;

    public function _initialize(): void
    {
        $this->standardReporter = new Console($this->options, $this->output);
    }

    public function beforeSuite(SuiteEvent $event): void
    {
        $this->writeln("\n" . $event->getSuite()->getName());
    }

    public function success(TestEvent $event): void
    {
        $this->writeln("[+] {$this->nameOf($event)}");
    }

    public function fail(TestEvent $event): void
    {
        $this->writeln("[-] {$this->nameOf($event)}");
    }

    public function error(TestEvent $event): void
    {
        $this->writeln("[E] {$this->nameOf($event)}");
    }

    public function incomplete(TestEvent $event): void
    {
        $this->writeln("[I] {$this->nameOf($event)}");
    }

    public function skipped(TestEvent $event): void
    {
        $this->writeln("[S] {$this->nameOf($event)}");
    }

    public function useless(TestEvent $event): void
    {
        $this->writeln("[U] {$this->nameOf($event)}");
    }

    public function printResult(PrintResultEvent $event): void
    {
        $this->standardReporter->afterResult($event);
    }

    private static function nameOf(TestEvent $event): string
    {
        return OutputFormatter::escape(Descriptor::getTestSignature($event->getTest())) . sprintf(' (%.2Fs)', $event->getTime());
    }
}

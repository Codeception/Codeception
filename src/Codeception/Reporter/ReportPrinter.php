<?php

declare(strict_types=1);

namespace Codeception\Reporter;

use Codeception\Event\FailEvent;
use Codeception\Event\PrintResultEvent;
use Codeception\Event\TestEvent;
use Codeception\Events;
use Codeception\Lib\Console\Message;
use Codeception\Lib\Console\Output;
use Codeception\Lib\Interfaces\ConsolePrinter;
use Codeception\Test\Descriptor;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class ReportPrinter implements EventSubscriberInterface, ConsolePrinter
{
    private readonly Output $output;

    /** @param Output|array $output options are given if it's enabled as an extension */
    public function __construct(protected array $options, Output|array $output = [])
    {
        $this->output = $output instanceof Output ? $output : new Output($output);
    }

    public static function getSubscribedEvents(): array
    {
        return [
            Events::TEST_SUCCESS => 'testSuccess',
            Events::TEST_FAIL => 'testFailure',
            Events::TEST_ERROR => 'testError',
            Events::TEST_INCOMPLETE => 'testIncomplete',
            Events::TEST_SKIPPED => 'testSkipped',
            Events::TEST_USELESS => 'testUseless',
            Events::RESULT_PRINT_AFTER => 'afterResult',
        ];
    }

    private function printTestResult(TestEvent $event, string $result, string $style): void
    {
        $this->output->line(new Message(Descriptor::getTestAsString($event->getTest()))->width(75, '.')->getMessage() . $result, $style);
    }

    public function testSuccess(TestEvent $event): void
    {
        $this->printTestResult($event, 'Ok', 'ok');
    }

    public function testFailure(FailEvent $event): void
    {
        $this->printTestResult($event, 'FAIL', 'fail');
    }

    public function testError(FailEvent $event): void
    {
        $this->printTestResult($event, 'ERROR', 'fail');
    }

    public function testIncomplete(FailEvent $event): void
    {
        $this->printTestResult($event, 'Incomplete', 'pending');
    }

    public function testSkipped(FailEvent $event): void
    {
        $this->printTestResult($event, 'Skipped', 'pending');
    }

    public function testUseless(FailEvent $event): void
    {
        $this->printTestResult($event, 'Useless', 'pending');
    }

    public function afterResult(PrintResultEvent $event): void
    {
        $result = $event->getResult();
        $counts = array_filter(['Successful' => $result->successfulCount(), 'Failed' => $result->defects(), 'Incomplete' => $result->incompleteCount(), 'Skipped' => $result->skippedCount(), 'Useless' => $result->uselessCount()])
            ?: ['Successful' => 0];
        $this->output->line("\nCodeception Results\n" . implode('. ', array_map(static fn(string $kind, int $count) => "$kind: $count", array_keys($counts), $counts)) . '.');
    }
}

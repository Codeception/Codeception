<?php

declare(strict_types=1);

namespace Codeception\Subscriber;

use Codeception\Event\PrintResultEvent;
use Codeception\Internal\Options;
use Codeception\Internal\Report\ConsoleReport;
use Codeception\Lib\Console\Output;
use Symfony\Component\Console\Terminal;

class Console
{
    private readonly ConsoleReport $report;

    public function __construct(array $options, ?Output $output = null)
    {
        $this->report = new ConsoleReport($output ?? new Output($options), new Options(noArtifacts: $options['no-artifacts'] ?? false));
    }

    public function detectWidth(): int
    {
        return new Terminal()->getWidth();
    }

    public function afterResult(PrintResultEvent $event): void
    {
        $this->report->finish($event->getResult());
    }
}

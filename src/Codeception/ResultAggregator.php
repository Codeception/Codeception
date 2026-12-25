<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Event\FailEvent;
use Codeception\Internal\Outcome;
use Codeception\Internal\Status;

class ResultAggregator
{
    /** @var Outcome[] */
    private array $outcomes = [];

    /** @var array<string, int> */
    private array $counts = [];

    private int $tests = 0;

    public private(set) int $assertions = 0;

    public private(set) float $time = 0.0;

    private bool $shouldStop = false;

    /** @var array<string, bool> */
    private array $passed = [];

    public function __construct(private readonly int $maxDefects = 0)
    {
    }

    public function add(Outcome $outcome): void
    {
        $this->tests++;
        $this->record($outcome);
    }

    private function record(Outcome $outcome): void
    {
        foreach ($outcome->fails ? array_map($outcome->statusOf(...), $outcome->fails) : [$outcome->status] as $status) {
            $this->counts[$status->value] = $this->count($status) + 1;
        }
        $this->assertions += $outcome->assertions;
        $this->time += $outcome->time;
        if ($outcome->status !== Status::Success) {
            $this->outcomes[] = $outcome;
        }
        if ($this->maxDefects && $outcome->status->isDefect() && count($this->failedTests()) >= $this->maxDefects) {
            $this->stop();
        }
    }

    private function addFail(Status $status, FailEvent $event): void
    {
        $this->record(new Outcome($event->getTest(), $status, $event->getTime(), 0, '', [$event->getFail()]));
    }

    public function addError(FailEvent $event): void
    {
        $this->addFail(Status::Error, $event);
    }

    public function addFailure(FailEvent $event): void
    {
        $this->addFail(Status::Failure, $event);
    }

    public function addSkipped(FailEvent $event): void
    {
        $this->addFail(Status::Skipped, $event);
    }

    public function addIncomplete(FailEvent $event): void
    {
        $this->addFail(Status::Incomplete, $event);
    }

    public function addUseless(FailEvent $event): void
    {
        $this->addFail(Status::Useless, $event);
    }

    public function remember(string $signature, bool $hasPassed): void
    {
        $this->passed[$signature] = ($this->passed[$signature] ?? true) && $hasPassed;
    }

    public function remembersTests(): bool
    {
        return $this->passed !== [];
    }

    /** @param string[] $signatures */
    public function forget(array $signatures): void
    {
        $this->passed = array_diff_key($this->passed, array_flip($signatures));
    }

    public function hasPassed(string $signature): bool
    {
        return $this->passed[$signature] ?? false;
    }

    public function stop(): void
    {
        $this->shouldStop = true;
    }

    public function shouldStop(): bool
    {
        return $this->shouldStop;
    }

    public function count(?Status $status = null): int
    {
        return $status ? $this->counts[$status->value] ?? 0 : $this->tests;
    }

    public function defects(): int
    {
        return $this->count(Status::Failure) + $this->count(Status::Error);
    }

    public function wasSuccessful(): bool
    {
        return $this->defects() === 0;
    }

    public function wasSuccessfulIgnoringWarnings(): bool
    {
        return $this->wasSuccessful();
    }

    public function wasSuccessfulAndNoTestIsUselessOrSkippedOrIncomplete(): bool
    {
        return $this->wasSuccessful() && !$this->uselessCount() && !$this->skippedCount() && !$this->incompleteCount();
    }

    public function testCount(): int
    {
        return $this->tests;
    }

    public function successfulCount(): int
    {
        return $this->count(Status::Success);
    }

    public function assertionCount(): int
    {
        return $this->assertions;
    }

    /** Nothing is counted as a warning, the method is only kept for callers. */
    public function warningCount(): int
    {
        return 0;
    }

    public function failureCount(): int
    {
        return $this->count(Status::Failure);
    }

    public function errorCount(): int
    {
        return $this->count(Status::Error);
    }

    public function skippedCount(): int
    {
        return $this->count(Status::Skipped);
    }

    public function incompleteCount(): int
    {
        return $this->count(Status::Incomplete);
    }

    public function uselessCount(): int
    {
        return $this->count(Status::Useless);
    }

    /** @return FailEvent[] */
    public function failures(): array
    {
        return $this->fails(Status::Failure);
    }

    /** @return FailEvent[] */
    public function errors(): array
    {
        return $this->fails(Status::Error);
    }

    /** @return FailEvent[] */
    public function skipped(): array
    {
        return $this->fails(Status::Skipped);
    }

    /** @return FailEvent[] */
    public function incomplete(): array
    {
        return $this->fails(Status::Incomplete);
    }

    /** @return FailEvent[] */
    public function useless(): array
    {
        return $this->fails(Status::Useless);
    }

    /** @return FailEvent[] */
    public function fails(Status $status): array
    {
        $events = [];
        foreach ($this->outcomes as $outcome) {
            foreach ($outcome->fails as $fail) {
                if ($outcome->statusOf($fail) === $status) {
                    $events[] = new FailEvent($outcome->test, $fail, $outcome->time);
                }
            }
        }
        return $events;
    }

    /** @return TestInterface[] */
    public function failedTests(): array
    {
        return array_column(array_filter($this->outcomes, static fn(Outcome $outcome) => $outcome->status->isDefect()), 'test');
    }
}

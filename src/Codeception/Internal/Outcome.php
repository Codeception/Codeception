<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\TestInterface;

final readonly class Outcome
{
    /** @param \Throwable[] $fails */
    public function __construct(
        public TestInterface $test,
        public Status $status,
        public float $time,
        public int $assertions,
        public string $suite,
        public array $fails = [],
        public ?\Throwable $problemOfListener = null,
    ) {
    }

    public function withError(\Throwable $error): self
    {
        return new self($this->test, Status::Error, $this->time, $this->assertions, $this->suite, [...$this->fails, $error], $this->problemOfListener);
    }

    public function statusOf(\Throwable $fail): Status
    {
        return count($this->fails) === 1 ? $this->status : Status::of($fail);
    }

    public function softFailures(): int
    {
        return count(array_filter($this->test->getMetadata()->softFailures, static fn(\Throwable $fail) => Status::of($fail)->isDefect()));
    }

    public function getFail(): ?\Throwable
    {
        return $this->fails[0] ?? null;
    }
}

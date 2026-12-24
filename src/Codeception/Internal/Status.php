<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Events;
use Codeception\Exception\UselessTestException;

enum Status: string
{
    case Success = 'success';
    case Failure = 'failure';
    case Error = 'error';
    case Skipped = 'skipped';
    case Incomplete = 'incomplete';
    case Useless = 'useless';

    public static function of(\Throwable $fail): self
    {
        return match (true) {
            $fail instanceof UselessTestException => self::Useless,
            $fail instanceof \PHPUnit\Framework\IncompleteTest => self::Incomplete,
            $fail instanceof \PHPUnit\Framework\SkippedTest => self::Skipped,
            $fail instanceof \PHPUnit\Framework\AssertionFailedError => self::Failure,
            default => self::Error,
        };
    }

    public function event(): string
    {
        return match ($this) {
            self::Success => Events::TEST_SUCCESS,
            self::Failure => Events::TEST_FAIL,
            self::Error => Events::TEST_ERROR,
            self::Skipped => Events::TEST_SKIPPED,
            self::Incomplete => Events::TEST_INCOMPLETE,
            self::Useless => Events::TEST_USELESS,
        };
    }

    public function isDefect(): bool
    {
        return $this === self::Failure || $this === self::Error;
    }

    public function symbol(bool $ascii = false): string
    {
        return match ($this) {
            self::Success => $ascii ? '+' : '✔',
            self::Failure => $ascii ? 'x' : '✖',
            self::Error => 'E',
            self::Skipped => 'S',
            self::Incomplete => 'I',
            self::Useless => 'U',
        };
    }

    public function noun(int $count): string
    {
        $noun = $this->isDefect() ? $this->value : "$this->value test";
        return $count === 1 ? $noun : "{$noun}s";
    }

    public function plural(): string
    {
        return match ($this) {
            self::Success => 'Successful',
            self::Failure => 'Failures',
            self::Error => 'Errors',
            self::Skipped => 'Skipped',
            self::Incomplete => 'Incomplete',
            self::Useless => 'Useless',
        };
    }
}

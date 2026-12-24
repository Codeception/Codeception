<?php

declare(strict_types=1);

namespace Codeception\Internal;

/** An error, so that code that handles exceptions doesn't catch it. */
final class Terminated extends \Error
{
    public static ?self $last = null;

    public static function throwOnSignals(callable $before): void
    {
        if (!function_exists('pcntl_async_signals') || !function_exists('pcntl_signal')) {
            return;
        }
        pcntl_async_signals(true);
        foreach ([SIGINT, SIGTERM] as $signal) {
            pcntl_signal($signal, static function () use ($signal, $before): never {
                pcntl_signal($signal, SIG_DFL);
                $before();
                throw self::$last = new self('TESTS EXECUTION TERMINATED');
            });
        }
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Util;

use Codeception\Internal\Shell;
use Codeception\Lib\Console\Output;

class Debug
{
    private static ?Output $output = null;

    public static function setOutput(?Output $output): void
    {
        self::$output = $output;
    }

    public static function isEnabled(): bool
    {
        return self::$output !== null;
    }

    public static function debug(mixed $message): void
    {
        self::$output?->debug($message);
    }

    public static function confirm(string $question): bool
    {
        if (!self::$output) {
            return false;
        }
        if (function_exists('readline')) {
            $answer = readline("$question ");
        } else {
            self::$output->write("$question ");
            $answer = fgets(STDIN);
        }
        return $answer !== false && !preg_match('~^n~i', trim($answer));
    }

    public static function pause(array $vars = [], ?object $context = null): void
    {
        $context ??= debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 2)[1]['object'] ?? null;
        self::$output && Shell::start('Execution PAUSED', $vars, self::$output, $context);
    }
}

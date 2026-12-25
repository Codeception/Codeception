<?php

declare(strict_types=1);

namespace Codeception\Lib\Console;

use Symfony\Component\Console\Formatter\OutputFormatter;

class Colorizer
{
    public function colorize(string $diff): string
    {
        return implode("\n", array_map(static function (string $line): string {
            $text = OutputFormatter::escape($line);
            return match ($line[0] ?? '') {
                '+' => "<info>$text</info>",
                '-' => "<comment>$text</comment>",
                default => $text,
            };
        }, explode("\n", $diff)));
    }
}

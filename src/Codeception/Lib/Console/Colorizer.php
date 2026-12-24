<?php

declare(strict_types=1);

namespace Codeception\Lib\Console;

class Colorizer
{
    public function colorize(string $diff): string
    {
        return preg_replace(['~^(\+.*)$~m', '~^(-.*)$~m'], ['<info>$1</info>', '<comment>$1</comment>'], $diff) ?? $diff;
    }
}

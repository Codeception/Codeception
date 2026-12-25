<?php

declare(strict_types=1);

namespace Codeception\Lib\Console;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Formatter\OutputFormatterStyle;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

class Output extends ConsoleOutput
{
    public bool $ascii = false;

    /** @var array<string, list<string>> */
    private array $surroundings = [];

    /** @return array<string, OutputFormatterStyle> */
    public static function styles(): array
    {
        return [
            'bold' => new OutputFormatterStyle(null, null, ['bold']),
            'focus' => new OutputFormatterStyle('magenta', null, ['bold']),
            'ok' => new OutputFormatterStyle('green'),
            'fail' => new OutputFormatterStyle('red'),
            'pending' => new OutputFormatterStyle('yellow'),
            'notice' => new OutputFormatterStyle('yellow'),
            'debug' => new OutputFormatterStyle('cyan'),
            'dim' => new OutputFormatterStyle('gray'),
            'success' => new OutputFormatterStyle('black', 'green'),
            'warning' => new OutputFormatterStyle('black', 'yellow'),
            'error' => new OutputFormatterStyle('white', 'red'),
        ];
    }

    /** @param array{verbosity?: int, colors?: ?bool, ansi?: bool} $options */
    public function __construct(array $options = [])
    {
        parent::__construct($options['verbosity'] ?? self::VERBOSITY_NORMAL, $options['colors'] ?? null, new OutputFormatter(false, self::styles()));
        $this->ascii = !($options['ansi'] ?? true);
    }

    public function line(string $text = '', ?string $style = null): void
    {
        if (strpbrk($text, "<>\\\0\e") === false) {
            [$start, $end] = $style === null || $text === '' ? ['', ''] : $this->surroundings[$style . ($this->isDecorated() ? ' decorated' : '')] ??= explode('|', (string) $this->getFormatter()->format("<$style>|</$style>"));
            $this->writeln($start . $text . $end, self::OUTPUT_RAW);
            return;
        }
        $text = OutputFormatter::escape($text);
        $this->writeln($style === null ? $text : "<$style>$text</$style>");
    }

    public function debug(mixed $message): void
    {
        if (!is_string($message)) {
            $dumper = new CliDumper();
            $dumper->setColors(false);
            $message = rtrim((string) $dumper->dump(new VarCloner()->cloneVar($message), true));
        }
        $this->line('  ' . str_replace("\n", "\n  ", $message), 'debug');
    }

    public function message(string $message, mixed ...$arguments): Message
    {
        return new Message($arguments ? vsprintf($message, $arguments) : $message, $this);
    }

    public function notification(string $message): void
    {
        $this->writeln("<comment>$message</comment>");
    }

    public function isDebugging(): bool
    {
        return $this->getVerbosity() >= self::VERBOSITY_VERY_VERBOSE;
    }
}

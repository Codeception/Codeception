<?php

declare(strict_types=1);

namespace Codeception\Lib\Console;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Helper;

class Message implements \Stringable
{
    private const int VERBOSITIES = Output::VERBOSITY_QUIET | Output::VERBOSITY_NORMAL | Output::VERBOSITY_VERBOSE | Output::VERBOSITY_VERY_VERBOSE | Output::VERBOSITY_DEBUG;

    public function __construct(protected string $message, private readonly ?Output $output = null)
    {
    }

    public function with(mixed ...$arguments): static
    {
        $this->message = vsprintf($this->message, $arguments);
        return $this;
    }

    public function cut(int $length): static
    {
        $this->message = mb_substr($this->message, 0, $length, 'utf-8');
        return $this;
    }

    public function width(int $length, string $char = ' '): static
    {
        $this->message .= str_repeat($char, max(0, $length - $this->getLength()));
        return $this;
    }

    public function style(string $name): static
    {
        return $this->center("<$name>", "</$name>");
    }

    public function append(self|string $text): static
    {
        return $this->center('', (string) $text);
    }

    public function prepend(self|string $text): static
    {
        return $this->center((string) $text, '');
    }

    public function center(string $before, ?string $after = null): static
    {
        $this->message = $before . $this->message . ($after ?? $before);
        return $this;
    }

    public function getLength(bool $includeTags = false): int
    {
        return Helper::width($includeTags ? $this->message : Helper::removeDecoration($this->output?->getFormatter() ?? new OutputFormatter(false, Output::styles()), $this->message));
    }

    public function write(int $verbosity = Output::VERBOSITY_NORMAL): void
    {
        $this->output?->write($this->message, false, $verbosity & self::VERBOSITIES);
    }

    public function writeln(int $verbosity = Output::VERBOSITY_NORMAL): void
    {
        $this->output?->writeln($this->message, $verbosity & self::VERBOSITIES);
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function __toString(): string
    {
        return $this->message;
    }
}

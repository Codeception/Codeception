<?php

declare(strict_types=1);

namespace Codeception\Lib\Console;

use Codeception\Configuration;

class ReplHistory
{
    private static ?self $instance = null;

    /** @var string[] */
    private array $commands = [];

    public static function getInstance(): self
    {
        return self::$instance ??= new self();
    }

    public function add(string $command): void
    {
        $this->commands[] = $command;
    }

    /** @return string[] */
    public function getAll(): array
    {
        return $this->commands;
    }

    public function clear(): void
    {
        $this->commands = [];
    }

    public function save(): void
    {
        $this->commands && file_put_contents(Configuration::outputDir() . 'stashed-commands', implode("\n", $this->commands) . "\n", FILE_APPEND);
        $this->clear();
    }
}

<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Lib\Console\Output;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

abstract class Extension implements EventSubscriberInterface
{
    use Extension\SuiteInitSubscriberTrait;

    protected array $config = [];

    protected array $options = [];

    protected Output $output;

    public function __construct(array $config, array $options)
    {
        $this->config = array_merge($this->config, $config);
        $this->options = $options;
        $this->output = new Output($options);
        $this->_initialize();
    }

    public function _initialize()
    {
    }

    public function _reconfigure(array $config = []): void
    {
        Configuration::append($config);
    }

    /** @param string|iterable<string> $messages */
    protected function write(string|iterable $messages): void
    {
        ($this->options['silent'] ?? false) || $this->output->write($messages);
    }

    /** @param string|iterable<string> $messages */
    protected function writeln(string|iterable $messages): void
    {
        ($this->options['silent'] ?? false) || $this->output->writeln($messages);
    }

    public function getTestsDir(): string
    {
        return Configuration::testsDir();
    }

    public function getLogDir(): string
    {
        return Configuration::outputDir();
    }

    public function getDataDir(): string
    {
        return Configuration::dataDir();
    }

    public function getRootDir(): string
    {
        return Configuration::projectDir();
    }

    public function getGlobalConfig(): array
    {
        return Configuration::config();
    }
}

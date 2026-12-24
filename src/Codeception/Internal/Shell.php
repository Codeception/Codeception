<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Configuration;
use Codeception\Lib\Console\Output;

final class Shell
{
    /** @param array<string, mixed> $vars */
    public static function start(string $title, array $vars, Output $output, ?object $context = null): void
    {
        $hints = [...isset($vars['I']) ? ['$I-> to launch commands'] : [], ...$context ? ['$this-> to access the current ' . ($context instanceof \PHPUnit\Framework\TestCase ? 'test' : 'object')] : [], 'exit to exit'];
        $handler = function_exists('pcntl_signal_get_handler') ? pcntl_signal_get_handler(SIGINT) : null;
        $configuration = new \Psy\Configuration([
            'prompt' => '>> ',
            'startupMessage' => "<warning>$title</warning> All commands are saved to " . codecept_relative_path(Configuration::outputDir()) . '.pause.log, use ' . implode(', ', $hints),
            'historyFile' => Configuration::outputDir() . '.pause.log',
            'historySize' => 1000,
            'updateCheck' => 'never',
            'updateManualCheck' => 'never',
            'trustProject' => true,
            'interactiveMode' => \Psy\Configuration::INTERACTIVE_MODE_FORCED,
            'colorMode' => $output->isDecorated() ? \Psy\Configuration::COLOR_MODE_FORCED : \Psy\Configuration::COLOR_MODE_DISABLED,
        ]);
        // set here, as the user's own configuration overrides the options above: PsySH would run the code in a fork, where its changes are lost
        $configuration->setUsePcntl(false);
        $shell = new class ($configuration, $handler) extends \Psy\Shell {
            public function __construct(\Psy\Configuration $configuration, private readonly mixed $handler)
            {
                parent::__construct($configuration);
            }

            public function getInput(bool $interactive = true): void
            {
                Terminated::$last === null || throw new \Psy\Exception\BreakException();
                parent::getInput($interactive);
            }

            public function afterLoop(): void
            {
                parent::afterLoop();
                // PsySH removes the handler after each input
                $this->handler === null || pcntl_signal(SIGINT, $this->handler);
            }
        };
        $shell->setScopeVariables($vars);
        $context && $shell->setBoundObject($context);
        $shell->run();
        Terminated::$last === null || throw Terminated::$last; // PsySH only prints what is thrown on signals
    }
}

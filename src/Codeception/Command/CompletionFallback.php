<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class CompletionFallback extends Command
{
    protected const string DESCRIPTION = 'Same as `completion`';

    protected const array OPTIONS = [
        'generate-hook' => ['g', self::FLAG, 'Has no effect, kept for compatibility'],
        'program' => ['p', self::VALUE, 'Has no effect, kept for compatibility'],
        'use-vendor-bin' => ['', self::FLAG, 'Has no effect, kept for compatibility'],
        'shell-type' => ['', self::VALUE, 'Name of the shell, the current one by default'],
    ];

    protected function configure(): void
    {
        parent::configure();
        $this->setHidden(true);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $shell = $input->getOption('shell-type') ?? basename((string) getenv('SHELL'));
        return $this->getApplication()->find('completion')->run(new ArrayInput(['shell' => $shell ?: 'bash']), $output);
    }
}

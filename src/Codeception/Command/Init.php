<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Exception\ConfigurationException;
use Codeception\InitTemplate;
use Codeception\Internal\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Init extends Command
{
    protected const string DESCRIPTION = 'Sets up a project from a template: Acceptance, Api, Unit, Bootstrap, or your own';

    protected const array ARGUMENTS = ['template' => self::REQUIRED];

    protected const array OPTIONS = [
        'path' => ['', self::VALUE, 'Directory to set up'],
        'namespace' => ['s', self::VALUE, 'Namespace of tests and support classes'],
    ];

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = $input->getArgument('template');
        $class = class_exists($name) ? $name : 'Codeception\\Template\\' . ucfirst($name);
        if (!is_subclass_of($class, InitTemplate::class) || new \ReflectionClass($class)->isAbstract()) {
            throw new ConfigurationException("Template $name does not exist, there should be a class $class that extends " . InitTemplate::class);
        }
        $template = new $class($input, $output);
        $input->getOption('path') === null || $template->initDir($input->getOption('path'));
        $template->setup();
        return self::SUCCESS;
    }
}

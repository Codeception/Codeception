<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Command;
use Codeception\Template\Bootstrap as BootstrapTemplate;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Creates default config, tests directory and sample suites for current project.
 * Use this command to start building a test suite.
 *
 * By default, it will create 3 suites **Acceptance**, **Functional**, and **Unit**.
 *
 * * `codecept bootstrap` - creates `tests` dir and `codeception.yml` in current dir.
 * * `codecept bootstrap --empty` - creates `tests` dir without suites
 * * `codecept bootstrap --namespace Frontend` - creates tests, and uses `Frontend` namespace for actor classes and helpers.
 * * `codecept bootstrap --actor Wizard` - sets actor suffix to Wizard, to have `AcceptanceWizard`, `FunctionalWizard`, and `UnitWizard` actors in tests.
 * * `codecept bootstrap path/to/the/project` - provide different path to a project, where tests should be placed
 *
 */
class Bootstrap extends Command
{
    protected const array ARGUMENTS = ['path' => self::OPTIONAL];

    protected const array OPTIONS = [
        'namespace' => ['s', self::VALUE, 'Namespace of tests and support classes'],
        'actor' => ['a', self::VALUE, 'Suffix of actors'],
        'empty' => ['e', self::FLAG, "Don't create suites"],
    ];

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $template = new BootstrapTemplate($input, $output);
        $input->getArgument('path') === null || $template->initDir($input->getArgument('path'));
        $template->setup();
        return self::SUCCESS;
    }
}

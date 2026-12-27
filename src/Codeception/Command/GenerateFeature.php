<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Generator;
use Codeception\Test\Loader\Gherkin;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Generates Feature file (in Gherkin):
 *
 * * `codecept generate:feature suite Login`
 * * `codecept g:feature suite subdir/subdir/login.feature`
 * * `codecept g:feature suite login.feature -c path/to/project`
 *
 */
class GenerateFeature extends Generator
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED, 'feature' => self::REQUIRED];

    protected function generate(InputInterface $input, OutputInterface $output): void
    {
        $name = $input->getArgument('feature');
        $title = basename($name, '.feature');
        $this->write($output, rtrim($this->getSuiteConfig($input->getArgument('suite'))['path'], '/\\') . '/' . (str_ends_with($name, '.feature') ? $name : "$name.feature"), <<<GHERKIN
            Feature: $title
              In order to ...
              As a ...
              I need to ...

              Scenario: try $title

            GHERKIN, 'Feature');
        Gherkin::isAvailable() || $output->writeln('<comment>' . Gherkin::howToInstall('It') . '</comment>');
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Generator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Generates empty environment configuration file into envs dir:
 *
 *  * `codecept g:env firefox`
 *
 * Requires `envs` path to be specified in `codeception.yml`
 */
class GenerateEnvironment extends Generator
{
    protected const array ARGUMENTS = ['env' => self::REQUIRED];

    protected function generate(InputInterface $input, OutputInterface $output): void
    {
        $name = $input->getArgument('env');
        $directory = $this->getGlobalConfig()['paths']['envs'] ?: throw new \Codeception\Exception\ConfigurationException('Set `paths: envs:` in codeception.yml to the directory of environments');
        $this->write($output, "$directory/$name.yml", "# Settings of the `$name` environment, they override those of suites. For instance:\n#\n# modules:\n#     config:\n#         WebDriver:\n#             browser: $name\n", "$name config");
    }
}

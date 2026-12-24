<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Configuration;
use Codeception\Internal\Command;
use Codeception\Internal\Config\Projects;
use Codeception\Util\FileSystem;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Recursively cleans `output` directory and generated code.
 *
 * * `codecept clean`
 *
 *
 */
class Clean extends Command
{
    protected const array ARGUMENTS = ['path' => self::OPTIONAL];

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->loadConfig($input);
        $directories = [];
        foreach (Projects::load() as $_) {
            array_push($directories, Configuration::outputDir(), Configuration::supportDir() . '_generated');
        }
        foreach (array_filter($directories, is_dir(...)) as $directory) {
            $output->writeln('<info>Cleaning up ' . OutputFormatter::escape($directory) . '</info>');
            FileSystem::doEmptyDir($directory);
        }
        $output->writeln('Done');
        return self::SUCCESS;
    }
}

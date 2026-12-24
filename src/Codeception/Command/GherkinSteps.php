<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Command;
use Codeception\Internal\Inspector;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints all steps from all Gherkin contexts for a specific suite
 *
 * ```
 * codecept gherkin:steps Acceptance
 * ```
 */
class GherkinSteps extends Command
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED];

    protected const array OPTIONS = ['override' => ['o', self::VALUES, 'Override config values']];

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        new Inspector($input, $output)->steps();
        return self::SUCCESS;
    }
}

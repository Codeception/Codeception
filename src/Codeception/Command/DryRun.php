<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Command;
use Codeception\Internal\Inspector;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shows step-by-step execution process for scenario driven tests without actually running them.
 *
 * * `codecept dry-run Acceptance`
 * * `codecept dry-run Acceptance MyCest`
 * * `codecept dry-run Acceptance checkout.feature`
 * * `codecept dry-run tests/Acceptance/MyCest.php`
 *
 */
class DryRun extends Command
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED, 'test' => self::OPTIONAL];

    protected const array OPTIONS = ['override' => ['o', self::VALUES, 'Override config values']];

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        new Inspector($input, $output)->dryRun();
        return self::SUCCESS;
    }
}

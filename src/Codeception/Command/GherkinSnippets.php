<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Command;
use Codeception\Internal\Inspector;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Generates code snippets for matched feature files in a suite.
 * Code snippets are expected to be implemented in Actor or PageObjects
 *
 * Usage:
 *
 * * `codecept gherkin:snippets Acceptance` - snippets from all features of acceptance tests
 * * `codecept gherkin:snippets Acceptance feature/users` - snippets from `feature/users` dir of acceptance tests
 * * `codecept gherkin:snippets Acceptance user_account.feature` - snippets from a single feature file
 * * `codecept gherkin:snippets Acceptance feature/users/user_account.feature` - snippets from feature file in a dir
 */
class GherkinSnippets extends Command
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED, 'test' => self::OPTIONAL];

    protected const array OPTIONS = ['override' => ['o', self::VALUES, 'Override config values']];

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        new Inspector($input, $output)->snippets();
        return self::SUCCESS;
    }
}

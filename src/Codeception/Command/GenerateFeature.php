<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Generator;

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

    protected function generate(string $suite, string $name): void
    {
        $name = preg_replace('~\.feature$~', '', $name);
        $title = basename($name);
        $this->write(rtrim($this->getSuiteConfig($suite)['path'], '/\\') . "/$name.feature", <<<GHERKIN
            Feature: $title
              In order to ...
              As a ...
              I need to ...

              Scenario: try $title

            GHERKIN, 'Feature');
    }
}

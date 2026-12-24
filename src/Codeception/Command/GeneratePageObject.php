<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Generator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Generates PageObject. Can be generated either globally, or just for one suite.
 * If PageObject is generated globally it will act as UIMap, without any logic in it.
 *
 * * `codecept g:page Login`
 * * `codecept g:page Registration`
 * * `codecept g:page Acceptance Login`
 */
class GeneratePageObject extends Generator
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED, 'page' => self::OPTIONAL];

    protected function generate(InputInterface $input, OutputInterface $output): void
    {
        $name = $input->getArgument('page');
        [$suite, $name] = $name === null ? [null, $input->getArgument('suite')] : [$input->getArgument('suite'), $name];
        [$file, $namespace, $class] = $this->supportTarget('Page', $name, $suite);
        $constructor = $this->actorConstructor($suite);
        $this->write($output, $file, <<<PHP
            <?php

            declare(strict_types=1);
            $namespace
            class $class
            {
                public static string \$URL = '';

                // Locators of the page and its forms, e.g. public string \$usernameField = '#username';
            $constructor}

            PHP, 'PageObject');
    }
}

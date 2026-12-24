<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Generator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Creates empty Helper class.
 *
 * * `codecept g:helper MyHelper`
 * * `codecept g:helper "My\Helper"`
 */
class GenerateHelper extends Generator
{
    protected const array ARGUMENTS = ['name' => self::REQUIRED];

    protected function generate(InputInterface $input, OutputInterface $output): void
    {
        [$file, $namespace, $class] = $this->supportTarget('Helper', ucfirst($input->getArgument('name')));
        $this->write($output, $file, <<<PHP
            <?php

            declare(strict_types=1);
            $namespace
            // Public methods declared in a helper are available as actions of the actor

            class $class extends \\Codeception\\Module
            {
            }

            PHP, 'Helper');
    }
}

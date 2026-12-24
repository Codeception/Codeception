<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Generator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Generates Snapshot.
 * Snapshots can be used to test dynamic data.
 * If suite name is provided, an actor class will be included into placeholder
 *
 * * `codecept g:snapshot UserEmails`
 * * `codecept g:snapshot Products`
 * * `codecept g:snapshot Acceptance UserEmails`
 */
class GenerateSnapshot extends Generator
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED, 'snapshot' => self::OPTIONAL];

    protected function generate(InputInterface $input, OutputInterface $output): void
    {
        $name = $input->getArgument('snapshot');
        [$suite, $name] = $name === null ? [null, $input->getArgument('suite')] : [$input->getArgument('suite'), $name];
        [$file, $namespace, $class] = $this->supportTarget('Snapshot', $name, $suite);
        $constructor = $this->actorConstructor($suite);
        $this->write($output, $file, <<<PHP
            <?php

            declare(strict_types=1);
            $namespace
            class $class extends \\Codeception\\Snapshot
            {{$constructor}
                protected function fetchData(): array|string|false
                {
                    // return the data to compare with that of the first run
                    return [];
                }
            }

            PHP, 'Snapshot');
    }
}

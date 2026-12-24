<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Generator;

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

    protected function generate(string $suite, ?string $name): void
    {
        [$suite, $name] = $name === null ? [null, $suite] : [$suite, $name];
        [$file, $namespace, $class] = $this->supportTarget('Snapshot', $name, $suite);
        $constructor = $this->actorConstructor($suite);
        $this->write($file, <<<PHP
            <?php

            declare(strict_types=1);
            $namespace
            class $class extends \\Codeception\\Snapshot
            {{$constructor}
                protected function fetchData(): array|string|false
                {
                    // return the data to be compared with the one of the first run
                    return [];
                }
            }

            PHP, 'Snapshot');
    }
}

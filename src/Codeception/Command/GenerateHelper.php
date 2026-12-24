<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Generator;

/**
 * Creates empty Helper class.
 *
 * * `codecept g:helper MyHelper`
 * * `codecept g:helper "My\Helper"`
 */
class GenerateHelper extends Generator
{
    protected const array ARGUMENTS = ['name' => self::REQUIRED];

    protected function generate(string $name): void
    {
        [$file, $namespace, $class] = $this->supportTarget('Helper', ucfirst($name));
        $this->write($file, <<<PHP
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

<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Generator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Creates empty GroupObject - extension which handles all group events.
 *
 * * `codecept g:group Admin`
 */
class GenerateGroup extends Generator
{
    protected const array ARGUMENTS = ['group' => self::REQUIRED];

    protected function generate(InputInterface $input, OutputInterface $output): void
    {
        $name = $input->getArgument('group');
        [$file, $namespace, $class] = $this->supportTarget('Group', ucfirst($name));
        $group = mb_strtolower($this->getShortClassName($name));
        $this->write($output, $file, <<<PHP
            <?php

            declare(strict_types=1);
            $namespace
            use Codeception\\Event\\TestEvent;

            /** Listens to the events of tests of the group `$group`, enable it in codeception.yml at `extensions: enabled:` */
            class $class extends \\Codeception\\GroupObject
            {
                public static \$group = '$group';

                public function _before(TestEvent \$e): void
                {
                }

                public function _after(TestEvent \$e): void
                {
                }
            }

            PHP, 'Group object');
    }
}

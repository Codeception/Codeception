<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Exception\ConfigurationException;
use Codeception\Internal\ActorGenerator;
use Codeception\Internal\Generator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Generates Cest (scenario-driven object-oriented test) file:
 *
 * * `codecept generate:cest suite Login`
 * * `codecept g:cest suite subdir/subdir/testnameCest.php`
 * * `codecept g:cest suite LoginCest -c path/to/project`
 * * `codecept g:cest suite "App\Login"`
 *
 */
class GenerateCest extends Generator
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED, 'class' => self::REQUIRED];

    protected function generate(InputInterface $input, OutputInterface $output): void
    {
        $suite = $input->getArgument('suite');
        $config = $this->getSuiteConfig($suite);
        $actor = ActorGenerator::actorClass($config) ?? throw new ConfigurationException("Suite $suite has no actor, which tests of this format need");
        [$file, $namespace, $class] = $this->target($config['path'], self::testNamespace($config), $input->getArgument('class'), 'Cest');
        $parameter = $this->getShortClassName($actor) . ' $I';
        $this->write($output, $file, <<<PHP
            <?php

            declare(strict_types=1);
            $namespace
            use $actor;

            final class $class
            {
                public function _before($parameter): void
                {
                    // Code here will be executed before each test function.
                }

                // All `public` methods will be executed as tests.
                public function tryToTest($parameter): void
                {
                    // Write your test content here.
                }
            }

            PHP, 'Test');
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\ActorGenerator;
use Codeception\Internal\Generator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Generates skeleton for Unit Test that extends `Codeception\Test\Unit`.
 *
 * * `codecept g:test Unit User`
 * * `codecept g:test Unit "App\User"`
 */
class GenerateTest extends Generator
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED, 'class' => self::REQUIRED];

    protected function generate(InputInterface $input, OutputInterface $output): void
    {
        $config = $this->getSuiteConfig($input->getArgument('suite'));
        $actor = ActorGenerator::actorClass($config);
        [$file, $namespace, $class] = $this->target($config['path'], self::testNamespace($config), $input->getArgument('class'), 'Test');
        $import = $actor === null ? '' : "\nuse $actor;\n";
        $property = $actor === null ? '' : "    protected {$this->getShortClassName($actor)} \$tester;\n\n";
        $this->write($output, $file, <<<PHP
            <?php

            declare(strict_types=1);
            {$namespace}{$import}
            class $class extends \\Codeception\\Test\\Unit
            {
            $property    protected function _before(): void
                {
                }

                public function testSomeFeature(): void
                {
                }
            }

            PHP, 'Test');
    }
}

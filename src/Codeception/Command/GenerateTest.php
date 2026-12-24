<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\ActorGenerator;
use Codeception\Internal\Generator;

/**
 * Generates skeleton for Unit Test that extends `Codeception\Test\Unit`.
 *
 * * `codecept g:test Unit User`
 * * `codecept g:test Unit "App\User"`
 */
class GenerateTest extends Generator
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED, 'class' => self::REQUIRED];

    protected function generate(string $suite, string $class): void
    {
        $config = $this->getSuiteConfig($suite);
        $actor = ActorGenerator::actorClass($config);
        [$file, $namespace, $class] = $this->target($config['path'], self::testNamespace($config), $class, 'Test');
        $import = $actor === null ? '' : "\nuse $actor;\n";
        $property = $actor === null ? '' : "    protected {$this->getShortClassName($actor)} \$tester;\n\n";
        $this->write($file, <<<PHP
            <?php

            declare(strict_types=1);
            {$namespace}{$import}
            class $class extends \\Codeception\\Test\\Unit
            {
            $property    protected function _before()
                {
                }

                // tests
                public function testSomeFeature()
                {
                }
            }

            PHP, 'Test');
    }
}

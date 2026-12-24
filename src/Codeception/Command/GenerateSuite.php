<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Configuration;
use Codeception\Exception\ConfigurationException;
use Codeception\Internal\ActorGenerator;
use Codeception\Internal\Generator;
use Codeception\Lib\Di;
use Codeception\Lib\ModuleContainer;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Creates new test suite. Requires suite name, actor name is optional.
 *
 * * `codecept g:suite Api` -> Api + ApiTester
 * * `codecept g:suite Integration Code` -> Integration + Code
 * * `codecept g:suite Frontend Front` -> Frontend + Front
 *
 */
class GenerateSuite extends Generator
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED, 'actor' => self::OPTIONAL];

    protected function generate(InputInterface $input, OutputInterface $output): void
    {
        $suite = $input->getArgument('suite');
        preg_match('~^\w+$~', $suite) || throw new ConfigurationException("Suite name '$suite' contains invalid characters, only letters, numbers and underscores are allowed");
        $config = $this->getGlobalConfig();
        $suite = ucfirst($suite);
        $actor = $input->getArgument('actor') ?? $suite . ($config['actor_suffix'] ?? 'Tester');
        preg_match('~^[a-z_\x80-\xff][\w\x80-\xff]*$~i', $actor) || throw new ConfigurationException("'$actor' is not a valid name for an actor");
        self::assertIsNoKeyword($actor);
        $this->write($output, Configuration::testsDir() . "$suite.suite.yml", <<<YAML
            # Suite configuration, see https://codeception.com/docs/reference/Configuration
            #
            # Actions of the modules become methods of the actor.

            actor: $actor
            modules:
                enabled:
                    # add modules and helpers here

            YAML, 'Configuration');
        $generator = new ActorGenerator(['actor' => $actor] + $config, new ModuleContainer(new Di()));
        if ($this->createFile(Configuration::supportDir() . "$actor.php", $generator->actorCode())) {
            $this->createFile(Configuration::supportDir() . $generator->actionsFile(), $generator->actionsCode(), true);
            $output->writeln('Actor was created in ' . self::shown(Configuration::supportDir() . "$actor.php"));
        }
        $this->createFile(Configuration::testsDir() . "$suite/.gitkeep", '');
        if ($bootstrap = $config['settings']['bootstrap'] ?? null) {
            $this->createFile(Configuration::testsDir() . "$suite/$bootstrap", "<?php\n\n// This is loaded before the tests of the suite\n");
        }
        $output->writeln("<info>Suite $suite generated</info>");
    }
}

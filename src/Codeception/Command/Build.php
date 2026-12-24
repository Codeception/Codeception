<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Configuration;
use Codeception\Exception\ConfigurationException;
use Codeception\Internal\ActorGenerator;
use Codeception\Internal\Command;
use Codeception\Internal\Config\Projects;
use Codeception\SuiteManager;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * Generates Actor classes from suite configs.
 * Actor classes are auto-generated. Use this command to generate them manually.
 *
 * * `codecept build`
 * * `codecept build path/to/project`
 *
 */
class Build extends Command
{
    protected const array ARGUMENTS = ['path' => self::OPTIONAL];

    protected const array OPTIONS = ['override' => ['o', self::VALUES, 'Override config values']];

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->loadConfig($input);
        foreach (Projects::load() as $_) {
            $this->buildActors($output);
        }
        return self::SUCCESS;
    }

    private function buildActors(OutputInterface $output): void
    {
        foreach ($this->getSuites() as $suite) {
            $settings = $this->getSuiteConfig($suite);
            $actor = ActorGenerator::actorClass($settings);
            if ($actor === null) {
                continue;
            }
            $manager = new SuiteManager(new EventDispatcher(), $suite, $settings);
            $manager->createModules();
            $generator = new ActorGenerator($settings, $manager->getModuleContainer());
            $this->save($generator->actionsFile(), $generator->actionsCode(), true);
            class_exists($actor) || $this->save("{$this->getShortClassName($actor)}.php", $generator->actorCode());
            $output->writeln("<info>{$actor}Actions.php generated successfully.</info> Modules: " . implode(', ', array_keys($manager->getModuleContainer()->all())));
        }
    }

    private function save(string $file, string $code, bool $isForced = false): void
    {
        $file = Configuration::supportDir() . $file;
        @$this->createFile($file, $code, $isForced) || is_file($file) && !$isForced || throw new ConfigurationException("$file can't be written");
    }
}

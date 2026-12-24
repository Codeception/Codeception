<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Configuration;
use Codeception\Event\SuiteEvent;
use Codeception\Event\TestEvent;
use Codeception\Events;
use Codeception\Exception\ConfigurationException;
use Codeception\Internal\ActorGenerator;
use Codeception\Internal\Command;
use Codeception\Internal\Extensions;
use Codeception\Internal\PhpUnit;
use Codeception\Internal\Runner;
use Codeception\Internal\Shell;
use Codeception\Lib\Console\Output;
use Codeception\SuiteManager;
use Codeception\Test\Cept;
use Codeception\Util\Debug;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * Try to execute test commands in run-time. You may try commands before writing the test.
 *
 * * `codecept console Acceptance` - starts acceptance suite environment. If you use WebDriver you can manipulate browser with Codeception commands.
 */
class Console extends Command
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED];

    protected const array OPTIONS = self::OVERRIDE + [
        'env' => ['', self::VALUE, 'Environment to use'],
    ];

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output = $output instanceof Output ? $output : new Output();
        Debug::setOutput($output);
        $config = $this->loadConfig($input);
        $name = Runner::suiteNamed($input->getArgument('suite'));
        $settings = Configuration::suiteSettings($name, $config, $input->getOption('env'));
        $actor = ActorGenerator::actorClass($settings) ?? throw new ConfigurationException("Interactive shell can't be started without an actor, which suite $name doesn't have");
        PhpUnit::prepare();
        $dispatcher = new EventDispatcher();
        Extensions::load($settings['extensions'], $dispatcher, ['verbosity' => $output->getVerbosity(), 'colors' => $output->isDecorated()] + $input->getOptions() + $config['settings']);
        $manager = new SuiteManager($dispatcher, $name, $settings);
        $manager->initialize();
        $test = new Cept('console', '');
        $modules = $manager->getModuleContainer()->all();
        $test->getMetadata()->setServices(['di' => $manager->di, 'dispatcher' => $dispatcher, 'modules' => $manager->getModuleContainer()]);
        $test->getMetadata()->setCurrent(['actor' => $actor, 'suite' => $name, 'env' => (string) $input->getOption('env'), 'modules' => $modules]);
        function_exists('pcntl_signal') && pcntl_signal(SIGINT, SIG_IGN);
        $dispatcher->dispatch(new TestEvent($test), Events::TEST_PARSED);
        $dispatcher->dispatch(new SuiteEvent($manager->getSuite(), $settings), Events::SUITE_BEFORE);
        try {
            $dispatcher->dispatch(new TestEvent($test), Events::TEST_BEFORE);
            Shell::start("Interactive console of suite $name", ['I' => $test->createActor()], $output);
        } finally {
            try {
                $dispatcher->dispatch(new TestEvent($test), Events::TEST_AFTER);
            } finally {
                $dispatcher->dispatch(new SuiteEvent($manager->getSuite(), $settings), Events::SUITE_AFTER);
                foreach ($manager->hooks->takeProblems() as $problem) {
                    $output->line($problem->getMessage(), 'error');
                }
            }
        }
        return self::SUCCESS;
    }
}

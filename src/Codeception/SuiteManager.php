<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Event\FailEvent;
use Codeception\Event\SuiteEvent;
use Codeception\Exception\ConfigurationException;
use Codeception\Internal\ActorGenerator;
use Codeception\Internal\ClassFixtures;
use Codeception\Internal\Coverage;
use Codeception\Internal\Memory;
use Codeception\Internal\ModuleHooks;
use Codeception\Internal\Options;
use Codeception\Internal\Outcome;
use Codeception\Internal\PhpUnit;
use Codeception\Internal\RemoteCoverage;
use Codeception\Internal\Status;
use Codeception\Internal\Terminated;
use Codeception\Internal\TestOrder;
use Codeception\Internal\TestRunner;
use Codeception\Lib\Di;
use Codeception\Lib\GroupManager;
use Codeception\Lib\ModuleContainer;
use Codeception\Lib\Notification;
use Codeception\Test\Loader;
use Symfony\Component\EventDispatcher\EventDispatcher;

class SuiteManager
{
    public readonly Di $di;

    protected readonly ModuleContainer $moduleContainer;

    public readonly ModuleHooks $hooks;

    private readonly Suite $suite;

    private readonly array $settings;

    private readonly Options $options;

    private readonly ?string $actor;

    private bool $isBootstrapped = false;

    public function __construct(private readonly EventDispatcher $dispatcher, string $name, array $settings, Options|array $options = [])
    {
        $options && !$options instanceof Options && throw new \InvalidArgumentException('Options of a suite have to be instances of ' . Options::class);
        $this->options = $options ?: new Options();
        $this->settings = $settings + ['name' => $name, 'namespace' => '', 'current_environment' => null] + Configuration::$defaultSuiteSettings;
        $this->actor = ActorGenerator::actorClass($this->settings);
        $this->di = new Di();
        $this->moduleContainer = new ModuleContainer($this->di, $this->settings);
        $this->hooks = new ModuleHooks($this->moduleContainer);
        $this->suite = new Suite($dispatcher);
        $this->suite->setBaseName($name);
        $this->suite->backupGlobals((bool) $this->settings['backup_globals']);
        $environment = $this->settings['current_environment'];
        $this->suite->setName(ltrim("{$this->settings['namespace']}.$name", '.') . ($environment ? " ($environment)" : ''));
    }

    public function getSuite(): Suite
    {
        return $this->suite;
    }

    public function getModuleContainer(): ModuleContainer
    {
        return $this->moduleContainer;
    }

    public function createModules(): void
    {
        foreach (Configuration::modules($this->settings) as $name) {
            $this->moduleContainer->create($name);
        }
        $this->moduleContainer->validateConflicts();
        $this->suite->setModules($this->moduleContainer->all());
    }

    public function initialize(): void
    {
        $this->createModules();
        $this->dispatcher->addSubscriber($this->hooks);
        $this->dispatcher->dispatch(new SuiteEvent($this->suite, $this->settings), Events::MODULE_INIT);
        foreach ($this->moduleContainer->all() as $module) {
            $module->_initialize();
        }
        $this->suite->setModules($this->moduleContainer->all());
        $this->loadBootstrap();
        if ($this->actor && !$this->options->noRebuild) {
            new ActorGenerator($this->settings, $this->moduleContainer)->build();
        }
        $this->dispatcher->dispatch(new SuiteEvent($this->suite, $this->settings), Events::SUITE_INIT);
    }

    public function loadBootstrap(): void
    {
        if ($this->isBootstrapped) {
            return;
        }
        $this->isBootstrapped = true;
        if ($bootstrap = $this->settings['bootstrap']) {
            $file = codecept_is_path_absolute($bootstrap) ? $bootstrap : $this->settings['path'] . $bootstrap;
            if (!is_file($file) && $bootstrap === Configuration::config()['settings']['bootstrap']) {
                Notification::warning("Bootstrap file $file of `settings: bootstrap:` doesn't exist", '');
                return;
            }
            is_file($file) || throw new ConfigurationException("Bootstrap file $file can't be loaded");
            Application::loadConsole();
            require_once $file;
        }
    }

    public function loadTests(?string $path = null): void
    {
        $this->loadBootstrap();
        $loader = new Loader($this->settings);
        mt_srand($this->options->seed);
        $loader->loadTests($path);
        mt_srand();
        $groups = array_replace(Configuration::config()['groups'], $this->settings['groups']);
        $groups = $groups ? new GroupManager($groups) : null;
        $environment = $this->settings['current_environment'];
        $current = [
            'actor' => $this->actor,
            'suite' => $this->settings['name'],
            'suite_namespace' => $this->settings['suite_namespace'] ?? '',
            'env' => (string) $environment,
            'modules' => $this->moduleContainer->all(),
        ];
        $services = $this->services();
        $tests = $this->suite->getTests();
        foreach ($loader->getTests() as $test) {
            $metadata = $test->getMetadata();
            if ($this->options->filter?->accepts($test) === false || ($metadata->getEnv() && !$this->matchesEnvironment($test, $environment))) {
                continue;
            }
            $metadata->setGroups($groups ? $groups->groupsForTest($test) : $metadata->getGroups());
            if (!$this->matchesGroups($metadata->getGroups())) {
                continue;
            }
            $metadata->setCurrent($current);
            $metadata->shareServices($services);
            if (!in_array($test::class, [Test\Cest::class, Test\Cept::class, Test\Gherkin::class], true) && method_exists($test, 'preload')) {
                $test->preload();
            }
            $tests[] = $test;
        }
        if (array_any($tests, static fn(TestInterface $test) => $test->getMetadata()->getDependencies() !== [])) {
            $tests = TestOrder::resolveDependencies($tests);
        }
        if ($this->options->shard) {
            $tests = TestOrder::shard($tests, ...$this->options->shard);
        }
        if ($this->isShuffled()) {
            $tests = TestOrder::resolveDependencies(TestOrder::shuffle($tests, $this->options->seed));
        }
        $this->suite->setTests($tests);
    }

    private function services(): array
    {
        return ['di' => clone $this->di, 'dispatcher' => $this->dispatcher, 'modules' => $this->moduleContainer];
    }

    public function isShuffled(): bool
    {
        return (bool) $this->settings['shuffle'];
    }

    /** @param string[] $groups */
    private function matchesGroups(array $groups): bool
    {
        return (!$this->options->groups || array_intersect($this->options->groups, $groups)) && (!$this->options->skipGroups || !array_intersect($this->options->skipGroups, $groups));
    }

    private function matchesEnvironment(TestInterface $test, ?string $current): bool
    {
        $required = array_map(
            static fn(string $environments) => implode(',', array_filter(array_map(trim(...), explode(',', $environments)), static fn(string $environment) => $environment !== '')),
            $test->getMetadata()->getEnv(),
        );
        if (in_array('', $required, true)) {
            return true;
        }
        foreach ($required as $environments) {
            foreach (array_diff_key(array_flip(explode(',', $environments)), $this->settings['env'] ?? []) as $unknown => $_) {
                Notification::warning("Environment $unknown was not configured but used in test", Test\Descriptor::getTestFullName($test));
            }
        }
        return $current !== null && array_any($required, static fn(string $environments) => !array_diff(explode(',', $environments), explode(',', $current)));
    }

    /** @param (callable(Outcome): void)|null $report */
    public function run(ResultAggregator $result, ?callable $report = null, ?Coverage $coverage = null): void
    {
        $errorHandler = new Subscriber\ErrorHandler();
        $errorHandler->handle($event = new SuiteEvent($this->suite, $this->settings));
        $this->hooks->coverage = $coverage === null ? null : RemoteCoverage::create($this->moduleContainer, $this->settings, $coverage);
        $failure = null;
        try {
            $this->dispatcher->dispatch($event, Events::SUITE_BEFORE);
            $this->runTests($result, $report, $coverage);
        } catch (\Throwable $e) {
            $failure = $e;
        }
        try {
            $this->dispatcher->dispatch(new SuiteEvent($this->suite, $this->settings, $result), Events::SUITE_AFTER);
        } catch (\Throwable $e) {
            $failure ??= $e;
            $this->hooks->afterSuite();
        }
        $failure ??= $this->hooks->takeProblems()[0] ?? null;
        $errorHandler->onFinish($event);
        $failure && throw $failure;
    }

    private function runTests(ResultAggregator $result, ?callable $report, ?Coverage $coverage): void
    {
        $reportsUseless = (bool) $this->settings['report_useless_tests'];
        if ($reportsUseless && !PhpUnit::isInstalled()) {
            $reportsUseless = false;
            Notification::warning("'report_useless_tests' has no effect, as only PHPUnit counts assertions", '');
        }
        $tests = $this->suite->getTests();
        $runner = new TestRunner($this->dispatcher, $this->hooks, $this->suite->getName(), $result, $reportsUseless, TestOrder::cycles($tests));
        $result->remembersTests() && $result->forget(array_map(Test\Descriptor::getTestSignature(...), $tests));
        $fixtures = new ClassFixtures($tests);
        $memory = new Memory((bool) $this->settings['release_stringable_step_arguments']);
        $services = ['di' => $this->di] + $this->services();
        try {
            foreach ($tests as $test) {
                if ($result->shouldStop()) {
                    break;
                }
                if ($this->suite->backupsGlobals && $test instanceof Test\TestCaseWrapper) {
                    $test->getTestCase()->setBackupGlobals(true);
                }
                $isTestCase = $test instanceof Test\TestCaseWrapper;
                $outcome = $runner->run($test, $isTestCase ? $fixtures->before($test) : null, $coverage);
                $problem = $isTestCase ? $fixtures->after($test) : null;
                $isTerminated = $problem instanceof Terminated;
                if ($problem && !$isTerminated) {
                    $outcome = $outcome->withError($problem);
                }
                $result->add($outcome);
                $report && $report($outcome);
                $outcome->problemOfListener && throw $outcome->problemOfListener;
                $isTerminated && throw $problem;
                $problem && $this->dispatcher->dispatch(new FailEvent($test, $problem, $outcome->time), Events::TEST_ERROR);
                $outcome->status === Status::Success && $memory->release($test, $services);
            }
        } finally {
            $failure = $fixtures->finish();
        }
        $failure ??= $memory->failure;
        $failure && throw $failure;
    }
}

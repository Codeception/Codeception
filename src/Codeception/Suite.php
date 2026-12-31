<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Event\FailEvent;
use Codeception\Event\SuiteEvent;
use Codeception\Event\TestEvent;
use Codeception\Exception\InvalidTestException;
use Codeception\Test\Descriptor;
use Codeception\Test\Interfaces\Dependent;
use Codeception\Test\Test;
use Codeception\Test\TestCaseWrapper;
use PHPUnit\Event\Facade;
use PHPUnit\Framework\IncompleteTestError;
use PHPUnit\Framework\SkippedTestError;
use PHPUnit\Framework\SkippedWithMessageException;
use PHPUnit\Runner\Version as PHPUnitVersion;
use PHPUnit\TextUI\CliArguments\Builder;
use PHPUnit\TextUI\Configuration\Registry;
use PHPUnit\TextUI\XmlConfiguration\DefaultConfiguration;
use Symfony\Component\EventDispatcher\EventDispatcher;

use function count;

class Suite
{
    /**
     * @var Array<string, Module>
     */
    protected array $modules = [];

    protected ?string $baseName = null;

    private bool $reportUselessTests = false;
    private bool $backupGlobals = false;
    private bool $beStrictAboutChangesToGlobalState = false;
    private bool $disallowTestOutput = false;
    private bool $collectCodeCoverage = false;
    private bool $verifyMocks = false;

    /**
     * @var Test[]
     */
    private array $tests = [];

    /** @var array<int, true> */
    private array $visited = [];

    public function __construct(private readonly EventDispatcher $dispatcher, private readonly string $name = '')
    {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function reportUselessTests(bool $enabled): void
    {
        $this->reportUselessTests = $enabled;
    }

    public function backupGlobals(bool $enabled): void
    {
        $this->backupGlobals = $enabled;
    }

    public function beStrictAboutChangesToGlobalState(bool $enabled): void
    {
        $this->beStrictAboutChangesToGlobalState = $enabled;
    }

    public function disallowTestOutput(bool $enabled): void
    {
        $this->disallowTestOutput = $enabled;
    }

    public function collectCodeCoverage(bool $enabled): void
    {
        $this->collectCodeCoverage = $enabled;
    }

    public function verifyMocks(bool $enabled): void
    {
        $this->verifyMocks = $enabled;
    }

    public function run(ResultAggregator $result): void
    {
        if ($this->tests === []) {
            return;
        }

        $needs = $this->getCircularCandidates();
        $this->dispatcher->dispatch(new SuiteEvent($this), 'suite.start');

        foreach ($this->tests as $test) {
            if ($result->shouldStop()) {
                break;
            }
            $this->dispatcher->dispatch(new TestEvent($test), Events::TEST_START);

            $others = $needs === [] ? null : $this->findCircularDependency(Descriptor::getTestSignature($test), $needs);
            if ($others !== null) {
                $test->setResultAggregator($result);
                $result->addTest($test);
                $message = 'This test depends on itself' . ($others === [] ? '' : ', through ' . implode(', ', $others));
                $failEvent = new FailEvent($test, new InvalidTestException($message), 0);
                $result->addError($failEvent);
                $this->fire(Events::TEST_ERROR, $failEvent);
                $this->dispatcher->dispatch(new TestEvent($test, 0), Events::TEST_END);
                continue;
            }

            if ($test instanceof TestInterface && $test->getMetadata()->isBlocked()) {
                $result->addTest($test);
                $skip = $test->getMetadata()->getSkip();
                if ($skip !== null) {
                    if (
                        version_compare(PHPUnitVersion::series(), '10.0', '<')
                        && class_exists(SkippedTestError::class)
                    ) {
                        $exception = new SkippedTestError($skip);
                    } else {
                        $exception = new SkippedWithMessageException($skip);
                    }
                    $failEvent = new FailEvent($test, $exception, 0);
                    $result->addSkipped($failEvent);
                    $this->dispatcher->dispatch($failEvent, Events::TEST_SKIPPED);
                }
                $incomplete = $test->getMetadata()->getIncomplete();
                if ($incomplete !== null) {
                    $exception = new IncompleteTestError($incomplete);
                    $failEvent = new FailEvent($test, $exception, 0);
                    $result->addIncomplete($failEvent);
                    $this->dispatcher->dispatch($failEvent, Events::TEST_INCOMPLETE);
                }
                $this->dispatcher->dispatch(new TestEvent($test, 0), Events::TEST_END);
                continue;
            }

            if ($test instanceof TestCaseWrapper) {
                $testCase = $test->getTestCase();
                if (PHPUnitVersion::series() < 10) {
                    $testCase->setBeStrictAboutChangesToGlobalState($this->beStrictAboutChangesToGlobalState);
                    $testCase->setBackupGlobals($this->backupGlobals);
                }
            }

            $test->setEventDispatcher($this->dispatcher);
            $test->reportUselessTests($this->reportUselessTests);
            $test->collectCodeCoverage($this->collectCodeCoverage);
            $test->verifyMocks($this->verifyMocks);
            $test->realRun($result);
        }
    }

    public function reorderDependencies(): void
    {
        $this->visited = [];
        $tests = [];
        foreach ($this->tests as $test) {
            $tests = array_merge($tests, $this->getDependencies($test));
        }

        $queue = [];
        $ids = [];
        foreach ($tests as $test) {
            if (in_array(spl_object_id($test), $ids, true)) {
                continue;
            }
            $ids[] = spl_object_id($test);
            $queue[] = $test;
        }
        $this->tests = $queue;
    }

    protected function getDependencies(Test $test): array
    {
        if (!$test instanceof Dependent) {
            return [$test];
        }
        $id = spl_object_id($test);
        if (isset($this->visited[$id])) {
            // added before, or part of a circular dependency
            return [];
        }
        $this->visited[$id] = true;

        $tests = [];
        foreach ($test->fetchDependencies() as $requiredTestName) {
            $required = $this->findMatchedTest($requiredTestName);
            if (!$required instanceof Test) {
                continue;
            }
            $tests = array_merge($tests, $this->getDependencies($required));
        }
        $tests[] = $test;
        return $tests;
    }

    protected function findMatchedTest(string $testSignature): ?Test
    {
        foreach ($this->tests as $test) {
            $signature = Descriptor::getTestSignature($test);
            if ($signature === $testSignature) {
                return $test;
            }
        }

        return null;
    }

    /**
     * @return array<string, string[]> dependencies of the tests that are part of a circular dependency or depend on one
     */
    private function getCircularCandidates(): array
    {
        $needs = [];
        foreach ($this->tests as $test) {
            if ($test instanceof Dependent && ($dependencies = $test->fetchDependencies()) !== []) {
                $signature = Descriptor::getTestSignature($test);
                $needs[$signature] = [...$needs[$signature] ?? [], ...$dependencies];
            }
        }
        // the tests are ordered, so without a circle nothing is left of the dependencies of a test when it is reached
        foreach ($needs as $signature => $dependencies) {
            $needs[$signature] = array_filter($dependencies, static fn(string $needed): bool => isset($needs[$needed]));
            if ($needs[$signature] === []) {
                unset($needs[$signature]);
            }
        }
        return $needs;
    }

    /**
     * @param array<string, string[]> $needs
     * @return string[]|null other tests of the shortest circle the test is in, null if it is in none
     */
    private function findCircularDependency(string $start, array $needs): ?array
    {
        $previous = [$start => null];
        $queue = [$start];
        for ($i = 0; $i < count($queue); $i++) {
            foreach ($needs[$queue[$i]] ?? [] as $needed) {
                if ($needed === $start) {
                    $others = [];
                    for ($name = $queue[$i]; $name !== $start; $name = $previous[$name]) {
                        $others[] = $name;
                    }
                    return array_reverse($others);
                }
                if (isset($needs[$needed]) && !array_key_exists($needed, $previous)) {
                    $previous[$needed] = $queue[$i];
                    $queue[] = $needed;
                }
            }
        }
        return null;
    }

    /**
     * @return Array<string,Module>
     */
    public function getModules(): array
    {
        return $this->modules;
    }

    /**
     * @param Array<string,Module> $modules
     */
    public function setModules(array $modules): void
    {
        $this->modules = $modules;
    }

    public function getBaseName(): string
    {
        return $this->baseName;
    }

    public function setBaseName(string $baseName): void
    {
        $this->baseName = $baseName;
    }

    protected function fire(string $eventType, TestEvent $event): void
    {
        $test = $event->getTest();
        foreach ($test->getMetadata()->getGroups() as $group) {
            $this->dispatcher->dispatch($event, $eventType . '.' . $group);
        }
        $this->dispatcher->dispatch($event, $eventType);
    }

    public function addTest(Test $test): void
    {
        $this->tests [] = $test;
    }

    /**
     * @return Test[]
     */
    public function getTests(): array
    {
        return $this->tests;
    }

    public function getTestCount(): int
    {
        return count($this->tests);
    }

    public function initPHPUnitConfiguration(): void
    {
        $cliParameters = [];
        if ($this->backupGlobals) {
            $cliParameters [] = '--globals-backup';
        }
        if ($this->beStrictAboutChangesToGlobalState) {
            $cliParameters [] = '--strict-global-state';
        }
        if ($this->disallowTestOutput) {
            $cliParameters [] = '--disallow-test-output';
        }

        // emitter must be injected in PHPUnit >= 13.4
        if (version_compare(PHPUnitVersion::series(), '13.4', '<')) {
            $builder = new Builder();
        } else {
            $emitter = Facade::emitter();
            $builder = new Builder($emitter);
        }

        $cliConfiguration = $builder->fromParameters($cliParameters);
        $xmlConfiguration = DefaultConfiguration::create();

        // emitter must be injected in PHPUnit >= 13.4
        if (version_compare(PHPUnitVersion::series(), '13.4', '<')) {
            Registry::init($cliConfiguration, $xmlConfiguration);
        } else {
            Registry::init($cliConfiguration, $xmlConfiguration, $emitter);
        }
    }
}

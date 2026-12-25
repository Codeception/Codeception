<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Internal\Attributes;
use Codeception\Scenario;
use Codeception\Test\Interfaces\ScenarioDriven;
use Codeception\Util\ReflectionHelper;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;
use PHPUnit\Util\DeepCloner;

class TestCaseWrapper extends Test
{
    /** @var array<string, mixed> */
    private static array $results = [];

    /** @param array<string, list<mixed>>|null $params */
    public function __construct(private TestCase $testCase, ?array $params = null)
    {
        $this->metadata = $testCase instanceof Unit ? $testCase->getMetadata() : new Metadata();
        $this->metadata->setName($testCase->name());
        $this->metadata->setFilename((string) new \ReflectionClass($testCase)->getFileName());
        $this->metadata->setParams($params ?? Attributes::ofMethod(new \ReflectionClass($testCase), $testCase->name()));
        $this->metadata->setFeature(Descriptor::getTestCaseNameAsString($testCase->name()));
        if ($testCase->dataName() !== '' || $testCase->usesDataProvider()) {
            $this->metadata->setIndex($testCase->dataName());
        }
    }

    public function getTestCase(): TestCase
    {
        return $this->testCase;
    }

    public function release(): void
    {
        $case = $this->testCase;
        [$name, $dataName, $data, $status, $assertions] = [$case->name(), $case->dataName(), $case->providedData(), $case->status(), $case->numberOfAssertionsPerformed()];
        [$metadata, $scenario] = [$this->metadata, $case instanceof Unit ? $case->getScenario() : null];
        $this->testCase = $ghost = new \ReflectionClass($case)->newLazyGhost(static function (TestCase $case) use ($name, $dataName, $data, $status, $assertions, $metadata, $scenario): void {
            $case->__construct($name);
            $case->setData($dataName, $data);
            $case->addToAssertionCount($assertions);
            \Closure::bind(static fn() => $case->status = $status, null, TestCase::class)();
            $case instanceof Unit && \Closure::bind(static fn() => [$case->metadata, $case->scenario] = [$metadata, $scenario], null, Unit::class)();
        });
        // the former test case would stay in memory
        $scenario && $ghost instanceof Unit && \Closure::bind(static fn() => $scenario->test = $ghost, null, Scenario::class)();
    }

    public function prepare(): void
    {
        $metadata = $this->getMetadata();
        $this->testCase instanceof Unit && $metadata->getDi()->set($this->testCase->getScenario());
        foreach ($metadata->getParam('prepare') ?? [] as $method) {
            $metadata->getDi()->injectDependencies($this->testCase, $method);
        }
    }

    public function test(): void
    {
        $case = $this->testCase;
        $input = [];
        foreach ($this->getMetadata()->getDependencies() as $dependency) {
            $name = self::dependencyName($dependency, $case::class);
            if (array_key_exists($name, self::$results)) {
                $result = self::$results[$name];
                $input[$name] = match (true) {
                    (bool) preg_match('~^clone\s~', $dependency) => DeepCloner::clone($result),
                    is_object($result) && preg_match('~^shallow\s?clone\s~i', $dependency) => clone $result,
                    default => $result,
                };
            }
        }
        $case->setDependencyInput($input);
        $this->configureBackups();
        // renamed in PHPUnit 13.4
        method_exists($case, 'runBare') ? $case->runBare() : $case->runLifecycle();
        self::$results[$this->getSignature()] = $case->result();
        // PHPUnit doesn't throw exceptions of the types that a test registers as failures
        $case->status()->isFailure() && throw new AssertionFailedError($case->status()->message());
    }

    private function configureBackups(): void
    {
        $params = $this->getMetadata()->getParam();
        $setters = ['backupglobals' => $this->testCase->setBackupGlobals(...), 'backupstaticproperties' => $this->testCase->setBackupStaticProperties(...)];
        foreach ($setters as $name => $set) {
            // annotations of these names, whose values are texts, have no effect since PHPUnit 12
            $values = array_filter($params[$name] ?? [], is_bool(...));
            $values && $set(end($values));
        }
        $this->testCase->setBackupGlobalsExcludeList($params['excludeglobalvariablefrombackup'] ?? []);
        $properties = [];
        foreach (array_chunk($params['excludestaticpropertyfrombackup'] ?? [], 2) as [$class, $property]) {
            $properties[$class][] = $property;
        }
        $this->testCase->setBackupStaticPropertiesExcludeList($properties);
    }

    /** Some assertions are only known to the test case, such as expectations of mocks. */
    public function getNumAssertions(): int
    {
        return parent::getNumAssertions() + $this->testCase->numberOfAssertionsPerformed();
    }

    public function getOutput(): string
    {
        return $this->testCase->expectsOutput() ? '' : $this->testCase->output();
    }

    public function getReportFields(): array
    {
        return ['name' => $this->testCase->nameWithDataSet(), 'class' => $this->testCase::class, 'file' => $this->getFileName()];
    }

    /** @return string[] */
    public function fetchDependencies(): array
    {
        return array_map(fn(string $name) => self::dependencyName($name, $this->testCase::class), $this->getMetadata()->getDependencies());
    }

    public static function dependencyName(string $dependency, string $class): string
    {
        $dependency = preg_replace('~^(?:(?:shallow ?)?clone|!clone|!shallowClone)\s+~i', '', $dependency) ?? $dependency;
        return method_exists($class, $dependency) ? "$class:$dependency" : str_replace('::', ':', $dependency);
    }

    public function getScenario(): ?Scenario
    {
        return $this->testCase instanceof ScenarioDriven || $this->testCase instanceof Unit ? $this->testCase->getScenario() : null;
    }

    protected function getImplementation(): array
    {
        return [$this->testCase::class, $this->testCase->name()];
    }

    public function getSignature(): string
    {
        return $this->testCase::class . ':' . $this->testCase->name();
    }

    public function toString(): string
    {
        return ReflectionHelper::getClassShortName($this->testCase) . ': ' . $this->getMetadata()->getFeature() . Descriptor::exampleSuffix($this->getMetadata());
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Internal\Attributes;
use Codeception\Internal\PhpUnit;
use Codeception\Scenario;
use Codeception\Subscriber\ErrorHandler;
use Codeception\Test\Interfaces\ScenarioDriven;
use Codeception\TestInterface;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestStatus\TestStatus;
use PHPUnit\Util\DeepCloner;

class TestCaseWrapper extends Test
{
    /** @var array<string, mixed> */
    private static array $results = [];

    private ?TestCase $testCase = null;

    /** @var class-string<TestCase> */
    private string $class;

    private string $method;

    private int|string $dataName = '';

    private array $data = [];

    private ?TestStatus $status = null;

    private int $assertions = 0;

    private ?Scenario $scenario = null;

    private ?string $signature = null;

    /** @param array<string, list<mixed>>|null $params */
    public function __construct(TestCase $testCase, ?array $params = null)
    {
        $this->testCase = $testCase;
        $this->class = $testCase::class;
        $this->method = $testCase->name();
        $this->metadata = $testCase instanceof Unit ? $testCase->getMetadata() : new Metadata();
        self::describe($this->metadata, $class = new \ReflectionClass($testCase), $this->method, $params ?? Attributes::ofMethod($class, $this->method));
        if ($testCase->dataName() !== '' || $testCase->usesDataProvider()) {
            $this->metadata->setIndex($testCase->dataName());
        }
    }

    private static function describe(Metadata $metadata, \ReflectionClass $class, string $method, array $params): void
    {
        $metadata->setName($method);
        $metadata->setFilename((string) $class->getFileName());
        $metadata->setParams($params);
        $metadata->setFeature(Descriptor::getTestCaseNameAsString($method));
    }

    /**
     * @param \ReflectionClass<covariant TestCase> $class
     * @param array<string, list<mixed>> $params
     * @param array<mixed> $sets
     * @return list<self>
     */
    public static function ofMethod(\ReflectionClass $class, string $method, array $params, array $sets): array
    {
        $first = new \ReflectionClass(self::class)->newInstanceWithoutConstructor();
        $first->class = $class->name;
        $first->method = $method;
        $first->metadata = new Metadata();
        self::describe($first->metadata, $class, $method, $params);
        $first->signature = "$class->name:$method";
        if ($sets === [null]) {
            return [$first];
        }
        $tests = [];
        foreach ($sets as $name => $data) {
            $tests[] = $test = clone $first;
            if ($data !== null) {
                $test->dataName = $name;
                $test->data = (array) $data;
                ($name !== '' || $test->data) && $test->metadata?->setIndex($name);
            }
        }
        return $tests;
    }

    /** @return class-string<TestCase> */
    public function className(): string
    {
        return $this->class;
    }

    public function getTestCase(): TestCase
    {
        return $this->testCase ??= $this->createTestCase();
    }

    private function createTestCase(): TestCase
    {
        static $restore = null, $connect = null;
        $case = new $this->class($this->method);
        if ($this->dataName !== '' || $this->data) {
            $case->setData($this->dataName, $this->data);
        }
        if ($case instanceof Unit) {
            $connect ??= \Closure::bind(static fn(Unit $case, ?Metadata $metadata, ?Scenario $scenario) => [$case->metadata, $case->scenario] = [$metadata, $scenario], null, Unit::class);
            $connect($case, $this->metadata, $this->scenario);
        }
        if ($this->status) {
            $restore ??= \Closure::bind(static fn(TestCase $case, TestStatus $status) => $case->status = $status, null, TestCase::class);
            $this->assertions > 0 && $case->addToAssertionCount($this->assertions);
            $restore($case, $this->status);
            $this->scenario && $case instanceof Unit && self::attach($this->scenario, $case);
        }
        return $case;
    }

    private static function attach(Scenario $scenario, TestInterface $test): void
    {
        static $attach = null;
        $attach ??= \Closure::bind(static fn(Scenario $scenario, TestInterface $test) => $scenario->test = $test, null, Scenario::class);
        $attach($scenario, $test);
    }

    public function release(): ?Scenario
    {
        static $scenarioOf = null;
        $case = $this->testCase;
        if (!$case) {
            return $this->scenario;
        }
        [$this->dataName, $this->data, $this->status, $this->assertions] = [$case->dataName(), $case->providedData(), $case->status(), $case->numberOfAssertionsPerformed()];
        if ($case instanceof Unit) {
            $scenarioOf ??= \Closure::bind(static fn(Unit $case) => $case->scenario, null, Unit::class);
            $this->scenario = $scenarioOf($case);
            $this->scenario && self::attach($this->scenario, $this);
        }
        $this->testCase = null;
        return $this->scenario;
    }

    public function prepare(): void
    {
        $metadata = $this->getMetadata();
        $case = $this->getTestCase();
        $case instanceof Unit && $metadata->getDi()->set($case->getScenario());
        foreach ($metadata->getParam('prepare') ?? [] as $method) {
            $metadata->getDi()->injectDependencies($case, $method);
        }
    }

    public function test(): void
    {
        $case = $this->getTestCase();
        $dependencies = $this->getMetadata()->getDependencies();
        $dependencies && $case->setDependencyInput($this->resultsOf($dependencies));
        $this->configureBackups($case);
        ErrorHandler::run($this->getMetadata()->getParam(), static fn() => PhpUnit::run($case));
        self::$results[$this->getSignature()] = $case->result();
        // PHPUnit doesn't throw exceptions of the types that a test registers as failures
        $case->status()->isFailure() && throw new AssertionFailedError($case->status()->message());
    }

    /**
     * @param string[] $dependencies
     * @return array<string, mixed>
     */
    private function resultsOf(array $dependencies): array
    {
        $input = [];
        foreach ($dependencies as $dependency) {
            $name = self::dependencyName($dependency, $this->class);
            if (array_key_exists($name, self::$results)) {
                $result = self::$results[$name];
                $input[$name] = match (true) {
                    (bool) preg_match('~^clone\s~', $dependency) => DeepCloner::clone($result),
                    is_object($result) && preg_match('~^shallow\s?clone\s~i', $dependency) => clone $result,
                    default => $result,
                };
            }
        }
        return $input;
    }

    private function configureBackups(TestCase $case): void
    {
        $params = $this->getMetadata()->getParam();
        foreach (['backupglobals' => 'setBackupGlobals', 'backupstaticproperties' => 'setBackupStaticProperties'] as $name => $setter) {
            // annotations of these names, whose values are texts, have no effect since PHPUnit 12
            $values = isset($params[$name]) ? array_filter($params[$name], is_bool(...)) : [];
            $values && $case->$setter(end($values));
        }
        isset($params['excludeglobalvariablefrombackup']) && $case->setBackupGlobalsExcludeList($params['excludeglobalvariablefrombackup']);
        $properties = [];
        foreach (array_chunk($params['excludestaticpropertyfrombackup'] ?? [], 2) as [$class, $property]) {
            $properties[$class][] = $property;
        }
        $properties && $case->setBackupStaticPropertiesExcludeList($properties);
    }

    /** Some assertions are only known to the test case, such as expectations of mocks. */
    public function getNumAssertions(): int
    {
        return parent::getNumAssertions() + ($this->testCase ? $this->testCase->numberOfAssertionsPerformed() : $this->assertions);
    }

    public function getOutput(): string
    {
        return !$this->testCase || $this->testCase->expectsOutput() ? '' : $this->testCase->output();
    }

    public function getReportFields(): array
    {
        return ['name' => $this->getTestCase()->nameWithDataSet(), 'class' => $this->class, 'file' => $this->getFileName()];
    }

    /** @return string[] */
    public function fetchDependencies(): array
    {
        return array_map(fn(string $name) => self::dependencyName($name, $this->class), $this->getMetadata()->getDependencies());
    }

    public static function dependencyName(string $dependency, string $class): string
    {
        $dependency = preg_replace('~^(?:(?:shallow ?)?clone|!clone|!shallowClone)\s+~i', '', $dependency) ?? $dependency;
        return method_exists($class, $dependency) ? "$class:$dependency" : str_replace('::', ':', $dependency);
    }

    public function getScenario(): ?Scenario
    {
        if ($this->scenario && !$this->testCase) {
            return $this->scenario;
        }
        $case = $this->getTestCase();
        return $case instanceof ScenarioDriven || $case instanceof Unit ? $case->getScenario() : null;
    }

    protected function getImplementation(): array
    {
        return [$this->class, $this->method];
    }

    public function getSignature(): string
    {
        return $this->signature ??= "$this->class:$this->method";
    }

    public function toString(): string
    {
        return substr((string) strrchr("\\$this->class", '\\'), 1) . ': ' . $this->getMetadata()->getFeature() . Descriptor::exampleSuffix($this->getMetadata());
    }
}

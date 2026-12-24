<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Internal\Attributes;
use Codeception\Test\Interfaces\ScenarioDriven;
use Codeception\Util\ReflectionHelper;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

class TestCaseWrapper extends Test
{
    /** @var array<string, mixed> */
    private static array $results = [];

    private static ?bool $hasLifecycleMethod = null;

    /** @param array<string, list<mixed>>|null $params */
    public function __construct(private readonly TestCase $testCase, ?array $params = null)
    {
        $this->metadata = $testCase instanceof Unit ? $testCase->getMetadata() : new Metadata();
        $this->metadata->setName($testCase->name());
        $this->metadata->setFilename((string) new \ReflectionClass($testCase)->getFileName());
        $this->metadata->setParams($params ?? Attributes::ofMethod($testCase::class, $testCase->name()));
        $this->metadata->setFeature(Descriptor::getTestCaseNameAsString($testCase->name()));
        if ($testCase->dataName() !== '' || $testCase->usesDataProvider()) {
            $this->metadata->setIndex($testCase->dataName());
        }
    }

    public function getTestCase(): TestCase
    {
        return $this->testCase;
    }

    public function prepare(): void
    {
        $this->testCase instanceof Unit && $this->metadata->getService('di')->set($this->testCase->getScenario());
        foreach ($this->metadata->getParam('prepare') ?? [] as $method) {
            $this->metadata->getService('di')->injectDependencies($this->testCase, $method);
        }
    }

    public function test(): void
    {
        $case = $this->testCase;
        $input = [];
        foreach ($this->metadata->getDependencies() as $dependency) {
            $name = self::dependencyName($dependency, $case::class);
            if (array_key_exists($name, self::$results)) {
                $result = self::$results[$name];
                $input[$name] = match (true) {
                    (bool) preg_match('~^clone\s~', $dependency) => self::deepClone($result),
                    is_object($result) && preg_match('~^shallow\s?clone\s~i', $dependency) => clone $result,
                    default => $result,
                };
            }
        }
        $case->setDependencyInput($input);
        $this->configureBackups();
        // renamed in PHPUnit 13.4
        (self::$hasLifecycleMethod ??= method_exists($case, 'runLifecycle')) ? $case->runLifecycle() : $case->runBare();
        self::$results[$this->getSignature()] = $case->result();
        // PHPUnit doesn't throw exceptions of the types that a test registers as failures
        $case->status()->isFailure() && throw new AssertionFailedError($case->status()->message());
    }

    private function configureBackups(): void
    {
        $params = $this->metadata->getParam();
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
        return array_map(fn(string $name) => self::dependencyName($name, $this->testCase::class), $this->metadata->getDependencies());
    }

    private static function deepClone(mixed $result): mixed
    {
        // PHPUnit required myclabs/deep-copy until it got a cloner of its own
        return class_exists(\PHPUnit\Util\DeepCloner::class) ? \PHPUnit\Util\DeepCloner::clone($result) : new \DeepCopy\DeepCopy()->copy($result);
    }

    public static function dependencyName(string $dependency, string $class): string
    {
        $dependency = preg_replace('~^(?:(?:shallow ?)?clone|!clone|!shallowClone)\s+~i', '', $dependency);
        return method_exists($class, $dependency) ? "$class:$dependency" : str_replace('::', ':', $dependency);
    }

    public function getScenario(): ?\Codeception\Scenario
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
        return ReflectionHelper::getClassShortName($this->testCase) . ': ' . $this->metadata->getFeature() . Descriptor::exampleSuffix($this->metadata);
    }
}

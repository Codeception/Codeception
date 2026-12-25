<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Test\TestCaseWrapper;
use Codeception\TestInterface;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\TestCase;

final class ClassFixtures
{
    /** @var array<class-string, int> */
    private array $remaining = [];

    /** @var array<class-string, \Throwable|null> */
    private array $failures = [];

    /** @param TestInterface[] $tests */
    public function __construct(array $tests)
    {
        foreach ($tests as $test) {
            if ($test instanceof TestCaseWrapper) {
                $class = $test->getTestCase()::class;
                $this->remaining[$class] = ($this->remaining[$class] ?? 0) + 1;
            }
        }
    }

    public function before(TestInterface $test): ?\Throwable
    {
        if (!$test instanceof TestCaseWrapper) {
            return null;
        }
        $class = new \ReflectionClass($test->getTestCase());
        if (!array_key_exists($class->name, $this->failures)) {
            $this->failures[$class->name] = self::call($class, 'setUpBeforeClass', 'BeforeClass');
        }
        return $this->failures[$class->name];
    }

    public function after(TestInterface $test): ?\Throwable
    {
        return $test instanceof TestCaseWrapper && --$this->remaining[$test->getTestCase()::class] === 0 ? $this->tearDown(new \ReflectionClass($test->getTestCase())) : null;
    }

    public function finish(): ?\Throwable
    {
        $failures = [];
        foreach ($this->failures as $class => $_) {
            $failures[] = $this->tearDown(new \ReflectionClass($class));
        }
        return array_find($failures, static fn(?\Throwable $failure) => $failure !== null);
    }

    private function tearDown(\ReflectionClass $class): ?\Throwable
    {
        $isSetUp = ($this->failures[$class->name] ?? null) === null;
        unset($this->failures[$class->name]);
        return $isSetUp ? self::call($class, 'tearDownAfterClass', 'AfterClass') : null;
    }

    private static function call(\ReflectionClass $class, string $method, string $attribute): ?\Throwable
    {
        $marked = [];
        foreach ($class->getMethods() as $reflection) {
            if ($reflection->class === Assert::class || $reflection->class === TestCase::class || $reflection->name === $method) {
                continue;
            }
            $isMarked = $reflection->getAttributes("PHPUnit\\Framework\\Attributes\\$attribute")
                || $reflection->getAttributes("Codeception\\Attribute\\$attribute")
                || preg_match("~@$attribute\\b~i", (string) $reflection->getDocComment());
            if ($isMarked) {
                $marked[] = $reflection;
            }
        }
        // like PHPUnit: by priority, then parents are set up first and torn down last
        $isSetUp = $attribute === 'BeforeClass';
        $rank = static function (\ReflectionMethod $reflection) use ($class, $method, $attribute, $isSetUp): array {
            $arguments = ($reflection->getAttributes("PHPUnit\\Framework\\Attributes\\$attribute")[0] ?? null)?->getArguments() ?? [];
            $depth = count(class_parents($reflection->name === $method ? $class->name : $reflection->class) ?: []);
            return [-($arguments['priority'] ?? $arguments[0] ?? 0), $isSetUp ? $depth : -$depth];
        };
        $own = $class->getMethod($method);
        $methods = $isSetUp ? [...array_reverse($marked), $own] : [$own, ...$marked];
        usort($methods, static fn(\ReflectionMethod $a, \ReflectionMethod $b) => $rank($a) <=> $rank($b));
        try {
            foreach ($methods as $reflection) {
                $isSetUp && PhpUnit::skipUnlessRequirementsAreMet($class, $reflection);
                $reflection->invoke(null);
            }
            return null;
        } catch (\Throwable $e) {
            return $e;
        }
    }
}

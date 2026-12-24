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
        $class = $test->getTestCase()::class;
        if (!array_key_exists($class, $this->failures)) {
            $this->failures[$class] = self::call($class, 'setUpBeforeClass', 'BeforeClass');
        }
        return $this->failures[$class];
    }

    public function after(TestInterface $test): ?\Throwable
    {
        return $test instanceof TestCaseWrapper && --$this->remaining[$class = $test->getTestCase()::class] === 0 ? $this->tearDown($class) : null;
    }

    public function finish(): ?\Throwable
    {
        $failures = array_map($this->tearDown(...), array_keys($this->failures));
        return array_find($failures, static fn(?\Throwable $failure) => $failure !== null);
    }

    private function tearDown(string $class): ?\Throwable
    {
        $isSetUp = ($this->failures[$class] ?? null) === null;
        unset($this->failures[$class]);
        return $isSetUp ? self::call($class, 'tearDownAfterClass', 'AfterClass') : null;
    }

    private static function call(string $class, string $method, string $attribute): ?\Throwable
    {
        $marked = array_filter(new \ReflectionClass($class)->getMethods(), static fn(\ReflectionMethod $reflection) => $reflection->name !== $method && !in_array($reflection->class, [Assert::class, TestCase::class], true) && (
            $reflection->getAttributes("PHPUnit\\Framework\\Attributes\\$attribute")
            || $reflection->getAttributes("Codeception\\Attribute\\$attribute")
            || preg_match("~@$attribute\\b~i", (string) $reflection->getDocComment())
        ));
        // like PHPUnit: by priority, then parents are set up first and torn down last
        $isSetUp = $attribute === 'BeforeClass';
        $rank = static function (\ReflectionMethod $reflection) use ($class, $method, $attribute, $isSetUp): array {
            $arguments = ($reflection->getAttributes("PHPUnit\\Framework\\Attributes\\$attribute")[0] ?? null)?->getArguments() ?? [];
            $depth = count(class_parents($reflection->name === $method ? $class : $reflection->class));
            return [-($arguments['priority'] ?? $arguments[0] ?? 0), $isSetUp ? $depth : -$depth];
        };
        $own = new \ReflectionMethod($class, $method);
        $methods = $isSetUp ? [...array_reverse($marked), $own] : [$own, ...$marked];
        usort($methods, static fn(\ReflectionMethod $a, \ReflectionMethod $b) => $rank($a) <=> $rank($b));
        try {
            foreach ($methods as $reflection) {
                $isSetUp && PhpUnit::skipUnlessRequirementsAreMet($class, $reflection->name);
                $reflection->invoke(null);
            }
            return null;
        } catch (\Throwable $e) {
            return $e;
        }
    }
}

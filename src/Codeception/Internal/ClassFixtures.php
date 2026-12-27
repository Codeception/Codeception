<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Subscriber\ErrorHandler;
use Codeception\Test\TestCaseWrapper;
use Codeception\TestInterface;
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
                $class = $test->className();
                $this->remaining[$class] = ($this->remaining[$class] ?? 0) + 1;
            }
        }
    }

    public function before(TestInterface $test): ?\Throwable
    {
        if (!$test instanceof TestCaseWrapper) {
            return null;
        }
        $class = $test->className();
        if (!array_key_exists($class, $this->failures)) {
            $this->failures[$class] = self::call($class, 'setUpBeforeClass', 'BeforeClass');
        }
        return $this->failures[$class];
    }

    public function after(TestInterface $test): ?\Throwable
    {
        return $test instanceof TestCaseWrapper && --$this->remaining[$test->className()] === 0 ? $this->tearDown($test->className()) : null;
    }

    public function finish(): ?\Throwable
    {
        $failures = [];
        foreach ($this->failures as $class => $_) {
            $failures[] = $this->tearDown($class);
        }
        return array_find($failures, static fn(?\Throwable $failure) => $failure !== null);
    }

    /** @param class-string $class */
    private function tearDown(string $class): ?\Throwable
    {
        $isSetUp = ($this->failures[$class] ?? null) === null;
        unset($this->failures[$class]);
        return $isSetUp ? self::call($class, 'tearDownAfterClass', 'AfterClass') : null;
    }

    /** @param class-string $class */
    private static function call(string $class, string $method, string $attribute): ?\Throwable
    {
        $marked = [];
        foreach (TestCaseMethods::of($class) as $reflection) {
            if ($reflection->name === $method) {
                continue;
            }
            $isMarked = $reflection->getAttributes("PHPUnit\\Framework\\Attributes\\$attribute")
                || $reflection->getAttributes("Codeception\\Attribute\\$attribute")
                || (($comment = $reflection->getDocComment()) !== false && preg_match("~@$attribute\\b~i", $comment));
            if ($isMarked) {
                $marked[] = $reflection;
            }
        }
        $own = new \ReflectionMethod($class, $method);
        $isSetUp = $attribute === 'BeforeClass';
        // attributes may contain requirements
        if (!$marked && $own->class === TestCase::class && !($isSetUp && new \ReflectionClass($class)->getAttributes())) {
            return null;
        }
        // like PHPUnit: by priority, then parents are set up first and torn down last
        $rank = static function (\ReflectionMethod $reflection) use ($class, $method, $attribute, $isSetUp): array {
            $arguments = ($reflection->getAttributes("PHPUnit\\Framework\\Attributes\\$attribute")[0] ?? null)?->getArguments() ?? [];
            $depth = count(class_parents($reflection->name === $method ? $class : $reflection->class) ?: []);
            return [-($arguments['priority'] ?? $arguments[0] ?? 0), $isSetUp ? $depth : -$depth];
        };
        $methods = $isSetUp ? [...array_reverse($marked), $own] : [$own, ...$marked];
        usort($methods, static fn(\ReflectionMethod $a, \ReflectionMethod $b) => $rank($a) <=> $rank($b));
        try {
            ErrorHandler::run(Attributes::ofClass(new \ReflectionClass($class)), static function () use ($methods, $class, $isSetUp): void {
                foreach ($methods as $reflection) {
                    $isSetUp && PhpUnit::skipUnlessRequirementsAreMet(new \ReflectionClass($class), $reflection);
                    $reflection->invoke(null);
                }
            });
            return null;
        } catch (\Throwable $e) {
            return $e;
        }
    }
}

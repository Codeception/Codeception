<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Test\Descriptor;
use Codeception\Test\Loader\Unit;
use Codeception\Test\TestCaseWrapper;
use Codeception\TestInterface;
use PHPUnit\Framework\TestCase;

final class TestOrder
{
    /**
     * @param TestInterface[] $tests
     * @return TestInterface[]
     */
    public static function shuffle(array $tests, int $seed): array
    {
        $randomizer = new \Random\Randomizer(new \Random\Engine\Mt19937($seed));
        $classes = [];
        foreach ($tests as $test) {
            $classes[self::className($test)][] = $test;
        }
        return array_merge(...array_map($randomizer->shuffleArray(...), $randomizer->shuffleArray(array_values($classes))));
    }

    /**
     * @param TestInterface[] $tests
     * @return TestInterface[]
     */
    public static function shard(array $tests, int $number, int $total): array
    {
        $tests = array_values($tests);
        $part = [];
        $position = 0;
        foreach (self::connected($tests) as $group) {
            if (intdiv($position * $total, count($tests)) === $number - 1) {
                array_push($part, ...$group);
            }
            $position += count($group);
        }
        return $part;
    }

    /**
     * @param TestInterface[] $tests
     * @return list<TestInterface[]>
     */
    private static function connected(array $tests): array
    {
        $tests = array_values($tests);
        $dependencies = array_map(self::dependenciesOf(...), $tests);
        $needed = array_flip(array_merge(...$dependencies));
        $leader = array_keys($tests);
        $find = static function (int $i) use (&$leader): int {
            while ($leader[$i] !== $i) {
                $i = $leader[$i] = $leader[$leader[$i]];
            }
            return $i;
        };
        $owner = $groups = [];
        foreach ($tests as $i => $test) {
            $signature = Descriptor::getTestSignature($test);
            foreach (isset($needed[$signature]) ? [$signature, ...$dependencies[$i]] : $dependencies[$i] as $name) {
                $leader[$find($i)] = $find($owner[$name] ??= $i);
            }
        }
        foreach ($tests as $i => $test) {
            $groups[$find($i)][] = $test;
        }
        return array_values($groups);
    }

    /**
     * @param TestInterface[] $tests
     * @return TestInterface[]
     */
    public static function resolveDependencies(array $tests): array
    {
        if (!array_any($tests, static fn(TestInterface $test) => $test->getMetadata()->getDependencies() !== [])) {
            return $tests;
        }
        $bySignature = $visited = $ordered = [];
        foreach ($tests as $test) {
            $bySignature[Descriptor::getTestSignature($test)][] = $test;
        }
        $visit = static function (TestInterface $test) use (&$visit, &$visited, &$ordered, &$bySignature): void {
            if (isset($visited[$id = spl_object_id($test)])) {
                return;
            }
            $visited[$id] = true;
            foreach (self::dependenciesOf($test) as $dependency) {
                $needed = $bySignature[$dependency] ?? [];
                unset($bySignature[$dependency]);
                array_map($visit, $needed);
            }
            $ordered[] = $test;
        };
        array_map($visit, $tests);
        return $ordered;
    }

    /**
     * @param TestInterface[] $tests in the order of resolveDependencies()
     * @return array<string, string[]>
     */
    public static function cycles(array $tests): array
    {
        if (!array_any($tests, static fn(TestInterface $test) => $test->getMetadata()->getDependencies() !== [])) {
            return [];
        }
        $needs = $last = $cycles = [];
        foreach (array_values($tests) as $position => $test) {
            $signature = Descriptor::getTestSignature($test);
            $needs[$signature] = [...$needs[$signature] ?? [], ...self::dependenciesOf($test)];
            $last[$signature] = $position;
        }
        foreach ($needs as $start => $dependencies) {
            if (isset($cycles[$start]) || !array_any($dependencies, static fn(string $name) => ($last[$name] ?? -1) >= $last[$start])) {
                continue;
            }
            $paths = [$start => []];
            for ($queue = [$start]; $queue && !isset($cycles[$start]);) {
                $name = array_shift($queue);
                foreach (array_intersect($needs[$name], array_keys($needs)) as $needed) {
                    if ($needed === $start) {
                        $cycle = [$start, ...$paths[$name]];
                        foreach ($cycle as $i => $member) {
                            $cycles[$member] ??= [...array_slice($cycle, $i + 1), ...array_slice($cycle, 0, $i)];
                        }
                        break;
                    }
                    if (!isset($paths[$needed])) {
                        $paths[$needed] = [...$paths[$name], $needed];
                        $queue[] = $needed;
                    }
                }
            }
        }
        return $cycles;
    }

    /** @return string[] */
    public static function dependenciesOf(TestInterface $test): array
    {
        $class = self::className($test);
        $names = array_map(static fn(string $name) => TestCaseWrapper::dependencyName($name, $class), $test->getMetadata()->getDependencies());
        return array_merge(...array_map(static fn(string $name) => str_ends_with($name, ':class') ? self::testsOf(substr($name, 0, -6)) : [$name], $names));
    }

    /** @return string[] */
    private static function testsOf(string $class): array
    {
        $methods = is_subclass_of($class, TestCase::class) ? array_filter(new \ReflectionClass($class)->getMethods(), Unit::isTest(...)) : [];
        return $methods ? array_values(array_map(static fn(\ReflectionMethod $method) => ltrim($class, '\\') . ":$method->name", $methods)) : ["$class:class"];
    }

    public static function className(TestInterface $test): string
    {
        return strstr(Descriptor::getTestSignature($test), ':', true) ?: Descriptor::getTestSignature($test);
    }
}

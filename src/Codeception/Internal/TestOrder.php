<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Test\Descriptor;
use Codeception\Test\TestCaseWrapper;
use Codeception\TestInterface;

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
        $bySignature = $ordered = [];
        foreach ($tests as $test) {
            $bySignature[Descriptor::getTestSignature($test)][] = $test;
        }
        $visit = static function (TestInterface $test) use (&$visit, &$ordered, $bySignature): void {
            if (isset($ordered[$id = spl_object_id($test)])) {
                return;
            }
            $ordered[$id] = false; // placeholder that also ends cycles
            foreach (self::dependenciesOf($test) as $dependency) {
                array_map($visit, $bySignature[$dependency] ?? []);
            }
            unset($ordered[$id]);
            $ordered[$id] = $test;
        };
        array_map($visit, $tests);
        return array_values($ordered);
    }

    /** @return string[] */
    public static function dependenciesOf(TestInterface $test): array
    {
        $class = self::className($test);
        return array_map(static fn(string $name) => TestCaseWrapper::dependencyName($name, $class), $test->getMetadata()->getDependencies());
    }

    public static function className(TestInterface $test): string
    {
        return strstr(Descriptor::getTestSignature($test), ':', true) ?: Descriptor::getTestSignature($test);
    }
}

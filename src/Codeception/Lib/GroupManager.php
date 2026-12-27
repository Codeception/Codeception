<?php

declare(strict_types=1);

namespace Codeception\Lib;

use Behat\Gherkin\Node\ScenarioInterface;
use Codeception\Exception\ConfigurationException;
use Codeception\Internal\Attributes;
use Codeception\Internal\Config\Projects;
use Codeception\Internal\Files;
use Codeception\Test\Cest;
use Codeception\Test\Descriptor;
use Codeception\Test\Gherkin;
use Codeception\Test\Loader\Unit;
use Codeception\Test\TestCaseWrapper;
use Codeception\TestInterface;
use PHPUnit\Framework\TestCase;

class GroupManager
{
    /** @var array<string, list<string>> */
    private array $patterns = [];

    /** @var array<string, array<string, list<string>>> names of tests by path and group, an empty one stands for all */
    private array $byPath = [];

    /** @var array<string, array{string, list<string>}> */
    private array $files = [];

    /** @param array<string, string|list<string>> $configuredGroups */
    public function __construct(array $configuredGroups)
    {
        foreach ($configuredGroups as $group => $source) {
            if (is_array($source)) {
                foreach ($source as $path) {
                    $this->add((string) $group, $path);
                }
                continue;
            }
            if (!str_ends_with((string) $group, '*')) {
                $this->addFile((string) $group, array_find(self::candidates($source), static fn(string $candidate) => is_file($candidate)) ?? codecept_absolute_path($source));
                continue;
            }
            $directories = self::directories($source);
            array_any($directories, static fn(string $directory) => is_dir(dirname($directory . $source))) || str_contains(dirname($source), '*') || throw new ConfigurationException("Directory of the group files $source does not exist");
            foreach (array_merge(...array_map(static fn(string $directory) => Files::matching($directory, $source), $directories)) as $file) {
                $prefix = rtrim(basename($source), '*');
                $names = [substr(basename($file), strlen(strstr($prefix, '*', true) ?: $prefix)), str_replace(str_replace('*', '', basename($source)), '', basename($file))];
                // the second one is the name in version 5
                foreach ($names as $name) {
                    $name = rtrim((string) $group, '*') . $name;
                    isset($this->patterns[$name]) || $this->addFile($name, $file);
                }
            }
        }
    }

    /** @return string[] included projects may name files relative to the project that is run */
    private static function directories(string $path): array
    {
        return codecept_is_path_absolute($path) ? [''] : array_unique([codecept_root_dir(), Projects::$root]);
    }

    /** @return string[] */
    private static function candidates(string $path): array
    {
        return array_map(static fn(string $directory) => $directory . $path, self::directories($path));
    }

    private function addFile(string $group, string $file): void
    {
        $lines = is_file($file) ? @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        $lines === false && Notification::warning("File of the group $group isn't readable", $file);
        foreach ($lines ?: [] as $line) {
            trim($line) === '' || $this->add($group, trim($line));
        }
        $this->patterns[$group] ??= [];
    }

    private function add(string $group, string $path): void
    {
        [$file, $test] = self::split($path);
        $path = preg_replace('~[/\\\\]+~', '/', $file) . strtr($test, '\\', '/');
        foreach (self::candidates($path) as $candidate) {
            [$file, $test] = self::split($candidate);
            if ($real = realpath($candidate) ?: realpath($file)) {
                $test = file_exists($candidate) ? '' : $test;
                $this->patterns[$group][] = strtr($real, '\\', '/') . $test;
                $this->byPath[strtr($real, '\\', '/')][$group][] = $test;
                return;
            }
        }
        throw new ConfigurationException("GroupManager: File or directory $path set in $group group does not exist");
    }

    /** @return array{string, string} the file, and the test in it with a colon in front */
    private static function split(string $path): array
    {
        $drive = preg_match('~^\w:[/\\\\]~', $path) ? 2 : 0;
        $length = $drive + strcspn($path, ':', $drive);
        return [substr($path, 0, $length), substr($path, $length)];
    }

    /** @return array<string, string[]> */
    public function toArray(): array
    {
        return array_filter($this->patterns);
    }

    private static function isTestNextTo(TestInterface|TestCase $test, string $name): bool
    {
        if ($test instanceof Gherkin) {
            return array_any($test->getFeatureNode()->getScenarios(), static fn(ScenarioInterface $scenario) => $scenario->getTitle() === $name);
        }
        if ($test instanceof TestCaseWrapper) {
            return $test->isNextTo($name);
        }
        $class = $test instanceof Cest ? $test->getTestInstance()::class : $test::class;
        $method = method_exists($class, $name) ? new \ReflectionMethod($class, $name) : null;
        return $method !== null && $method->name === $name && ($test instanceof Cest ? $method->isPublic() && !$method->isStatic() : Unit::isTest($method));
    }

    /** @return string[] */
    public function groupsForTest(TestInterface|\PHPUnit\Framework\Test $test): array
    {
        $groups = match (true) {
            $test instanceof TestInterface => $test->getMetadata()->getGroups(),
            $test instanceof TestCase => array_values(array_unique(Attributes::ofMethod(new \ReflectionClass($test), $test->name())['group'] ?? [])),
            default => [],
        };
        if (!$this->patterns || (!$test instanceof TestInterface && !$test instanceof TestCase)) {
            return $groups;
        }
        [$file, $ofDirectories] = $this->locate($test);
        if (!isset($this->byPath[$file])) {
            return $ofDirectories ? array_values(array_unique([...$groups, ...$ofDirectories])) : $groups;
        }
        $name = strtr(Descriptor::getNameInFile($test), '\\', '/');
        $metadata = $test instanceof TestInterface ? $test->getMetadata() : null;
        $base = $metadata?->getIndex() === null ? $name : ':' . strtr($metadata->getName(), '\\', '/');
        // methods and scenarios are matched by the beginning of their names, but data sets by the whole: #1 isn't #10
        $matches = static fn(string $pattern) => (str_starts_with($base, $pattern) && ($base === $pattern || !self::isTestNextTo($test, substr($pattern, 1)))) || trim($pattern) === trim($name)
            || ($test instanceof Gherkin && in_array(mb_strtolower($pattern), [mb_strtolower($base), ':' . mb_strtolower($test->getMetadata()->getFeature())], true));
        $matching = array_filter($this->byPath[$file], static fn(array $patterns) => in_array($name, $patterns, true) || array_any($patterns, $matches));
        return array_values(array_unique([...$groups, ...array_map(strval(...), array_keys($matching)), ...$ofDirectories]));
    }

    /** @return array{string, list<string>} */
    private function locate(TestInterface|TestCase $test): array
    {
        $given = $test instanceof TestInterface ? $test->getMetadata()->getFilename() : $test::class;
        if (!isset($this->files[$given])) {
            $path = codecept_absolute_path(Descriptor::getTestFileName($test));
            $file = $path = strtr(realpath($path) ?: $path, '\\', '/');
            $matching = [];
            for (; $path !== dirname($path); $path = dirname($path)) {
                $matching += array_filter($this->byPath[dirname($path)] ?? [], static fn(array $patterns) => in_array('', $patterns, true));
            }
            $this->files[$given] = [$file, array_map(strval(...), array_keys($matching))];
        }
        return $this->files[$given];
    }
}

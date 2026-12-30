<?php

declare(strict_types=1);

namespace Codeception\Lib;

use Behat\Gherkin\Node\FeatureNode;
use Behat\Gherkin\Node\OutlineNode;
use Codeception\Configuration;
use Codeception\Exception\ConfigurationException;
use Codeception\Test\Cest;
use Codeception\Test\Gherkin;
use Codeception\Test\Test;
use Codeception\Test\TestCaseWrapper;
use Codeception\Util\PathResolver;
use PHPUnit\Util\Test as TestUtil;
use ReflectionMethod;
use Symfony\Component\Finder\Finder;

use function realpath;

/**
 * Loads information for groups from external sources (config, filesystem)
 */
class GroupManager
{
    protected array $testsInGroups = [];

    protected string $rootDir;

    /** @param string[] $configuredGroups */
    public function __construct(protected array $configuredGroups)
    {
        $this->rootDir = Configuration::baseDir();
        $this->loadGroupsByPattern();
        $this->loadConfiguredGroupSettings();
    }

    /**
     * proceeds group names with asterisk:
     *
     * ```
     * "tests/_log/g_*" => [
     *      "tests/_log/group_1",
     *      "tests/_log/group_2",
     *      "tests/_log/group_3",
     * ]
     * ```
     */
    protected function loadGroupsByPattern(): void
    {
        foreach ($this->configuredGroups as $group => $pattern) {
            if (!str_contains($group, '*')) {
                continue;
            }

            $path = PathResolver::isPathAbsolute($pattern) ? dirname($pattern) : $this->rootDir . dirname($pattern);

            $files = Finder::create()->files()
                ->name(basename($pattern))
                ->sortByName()
                ->in($path);

            foreach ($files as $file) {
                $prefix = str_replace('*', '', $group);
                $pathPrefix = str_replace('*', '', basename($pattern));
                $groupName = $prefix . str_replace($pathPrefix, '', $file->getRelativePathname());
                $this->configuredGroups[$groupName] = dirname($pattern) . DIRECTORY_SEPARATOR . $file->getRelativePathname();
            }

            unset($this->configuredGroups[$group]);
        }
    }

    protected function loadConfiguredGroupSettings(): void
    {
        foreach ($this->configuredGroups as $group => $tests) {
            $this->testsInGroups[$group] = [];
            $testsArray = is_array($tests) ? $tests : $this->getTestsFromFile($tests);

            foreach ($testsArray as $test) {
                $file = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $test);
                $this->testsInGroups[$group][] = $this->normalizeFilePath($file, $group);
            }
        }
    }

    private function getTestsFromFile(string $tests): array
    {
        $path = codecept_is_path_absolute($tests) ? $tests : $this->rootDir . $tests;
        if (!is_file($path)) {
            return [];
        }

        $testsArray = [];
        $handle = fopen($path, 'r');
        if ($handle) {
            while (($test = fgets($handle, 4096)) !== false) {
                // if the current line is blank then we need to move to the next line
                // otherwise the current codeception directory becomes part of the group
                // which causes every single test to run
                if (trim($test) !== '') {
                    $testsArray[] = trim($test);
                }
            }
            fclose($handle);
        }
        return $testsArray;
    }

    private function normalizeFilePath(string $file, string $group): string
    {
        $pathParts = explode(':', $file);
        $isAbsolute = codecept_is_path_absolute($file);

        if ($isAbsolute) {
            if ($file[0] === '/' && count($pathParts) > 1) {
                // Take segment before first :
                $this->checkIfFileExists($pathParts[0], $group);
                return sprintf('%s:%s', realpath($pathParts[0]), implode(':', array_slice($pathParts, 1)));
            } elseif (count($pathParts) > 2) {
                // On Windows take segment before second :
                $fullPath = $pathParts[0] . ':' . $pathParts[1];
                $this->checkIfFileExists($fullPath, $group);
                return sprintf('%s:%s', realpath($fullPath), implode(':', array_slice($pathParts, 2)));
            }

            $this->checkIfFileExists($file, $group);
            return realpath($file);
        } elseif (!str_contains($file, ':')) {
            $dirtyPath = $this->rootDir . $file;
            $this->checkIfFileExists($dirtyPath, $group);
            return realpath($dirtyPath);
        }

        $dirtyPath = $this->rootDir . $pathParts[0];
        $this->checkIfFileExists($dirtyPath, $group);
        return sprintf('%s:%s', realpath($dirtyPath), implode(':', array_slice($pathParts, 1)));
    }

    private function checkIfFileExists(string $path, string $group): void
    {
        if (!file_exists($path)) {
            throw new ConfigurationException('GroupManager: File or directory ' . $path . ' set in ' . $group . ' group does not exist');
        }
    }

    public function groupsForTest(Test $test): array
    {
        $filename = (string)realpath($test->getFileName());
        $testName = $test->getName();
        $groups = $test->getMetadata()->getGroups();

        foreach ($this->testsInGroups as $group => $tests) {
            /** @var string[] $tests */
            foreach ($tests as $testPattern) {
                if ($this->matchesPattern($test, $filename, $testName, $testPattern)) {
                    $groups[] = $group;
                }
                if (
                    $test instanceof Gherkin
                    && mb_strtolower($filename . ':' . $test->getMetadata()->getFeature()) === mb_strtolower($testPattern)
                ) {
                    $groups[] = $group;
                }
            }
        }

        return array_unique($groups);
    }

    /**
     * A pattern is a directory, a file or a `file:testName` pair.
     * The name of a test selects only this test, any other beginning of a name selects all tests that start with it.
     */
    private function matchesPattern(Test $test, string $filename, string $testName, string $pattern): bool
    {
        if ($filename === $pattern || str_starts_with($filename, $pattern . DIRECTORY_SEPARATOR)) {
            return true;
        }
        if (!str_starts_with($pattern, $filename . ':')) {
            return false;
        }

        $name = substr($pattern, strlen($filename . ':'));

        return $name === $testName
            // examples of a scenario outline are named `title | values`
            || ($test instanceof Gherkin && str_starts_with($testName, $name . ' | '))
            || (str_starts_with($testName, $name) && !$this->isNameOfTest($test, $name));
    }

    /**
     * Tells if the class or feature of the given test has a test of this name.
     */
    private function isNameOfTest(Test $test, string $name): bool
    {
        if ($test instanceof Gherkin) {
            return in_array($name, $this->getScenarioNames($test->getFeatureNode()), true);
        }
        if (!$test instanceof Cest && !$test instanceof TestCaseWrapper) {
            return false;
        }

        $class = $test instanceof Cest ? $test->getTestInstance()::class : $test->getTestCase()::class;
        if (!method_exists($class, $name)) {
            return false;
        }
        $method = new ReflectionMethod($class, $name);
        // names of methods are case-insensitive, names of tests are not
        if ($method->getName() !== $name) {
            return false;
        }

        return $test instanceof Cest
            ? $method->isPublic() && !$method->isStatic()
            : TestUtil::isTestMethod($method);
    }

    /**
     * @return string[]
     */
    private function getScenarioNames(FeatureNode $feature): array
    {
        $names = [];
        foreach ($feature->getScenarios() as $scenario) {
            $names[] = (string)$scenario->getTitle();
            if ($scenario instanceof OutlineNode) {
                foreach ($scenario->getExamples() as $example) {
                    $names[] = $scenario->getTitle() . ' | ' . implode(', ', $example->getTokens());
                }
            }
        }

        return $names;
    }
}

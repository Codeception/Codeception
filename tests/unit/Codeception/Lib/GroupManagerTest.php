<?php

declare(strict_types=1);

namespace Codeception\Lib;

use Tests\Support\CodeTester;
use Codeception\Exception\ConfigurationException;
use Codeception\Stub;
use Codeception\Test\Loader\Gherkin as GherkinLoader;
use Codeception\Test\Metadata;
use Codeception\Test\TestCaseWrapper;
use Codeception\Test\Unit;
use Codeception\Util\ReflectionHelper;
use PHPUnit\Framework\TestCase;

class GroupManagerTest extends \Codeception\Test\Unit
{
    protected CodeTester $tester;

    protected GroupManager $manager;

    public function testGroupsFromArray()
    {
        $this->manager = new GroupManager(['important' => ['tests/data/group_manager_test/UserTest.php:testName', 'tests/data/group_manager_test/PostTest.php']]);
        $test1 = $this->makeTestCase('tests/data/group_manager_test/UserTest.php', 'testName');
        $test2 = $this->makeTestCase('tests/data/group_manager_test/PostTest.php');
        $test3 = $this->makeTestCase('UserTest.php', 'testNot');
        $this->assertContains('important', $this->manager->groupsForTest($test1));
        $this->assertContains('important', $this->manager->groupsForTest($test2));
        $this->assertNotContains('important', $this->manager->groupsForTest($test3));
    }

    public function testRealPathForFileWithMethodName()
    {
        $this->manager = new GroupManager(['important' => ['tests/data/group_manager_test/PostTest.php:testName']]);
        $test = $this->makeTestCase('tests/data/group_manager_test/PostTest.php', 'testName');
        $this->assertContains('important', $this->manager->groupsForTest($test));
    }

    public function testGroupsFromFile()
    {
        $this->manager = new GroupManager(['important' => 'tests/data/group_manager_test/test_groups']);
        $test1 = $this->makeTestCase('tests/data/group_manager_test//UserTest.php', 'testName');
        $test2 = $this->makeTestCase('tests/data/group_manager_test//PostTest.php');
        $test3 = $this->makeTestCase('tests/data/group_manager_test//UserTest.php', 'testNot');
        $this->assertContains('important', $this->manager->groupsForTest($test1));
        $this->assertContains('important', $this->manager->groupsForTest($test2));
        $this->assertNotContains('important', $this->manager->groupsForTest($test3));
    }

    public function testGroupWithRelativePathsFromFile()
    {
        $this->manager = new GroupManager(['important' => 'tests/data/group_manager_test/relative_paths']);
        $test1 = $this->makeTestCase('tests/data/group_manager_test/UserTest.php', 'testName');
        $test2 = $this->makeTestCase('tests/data/group_manager_test/PostTest.php');
        $test3 = $this->makeTestCase('tests/data/group_manager_test/UserTest.php', 'testNot');
        $this->assertContains('important', $this->manager->groupsForTest($test1));
        $this->assertContains('important', $this->manager->groupsForTest($test2));
        $this->assertNotContains('important', $this->manager->groupsForTest($test3));
    }

    public function testGroupsFromFileOnWindows()
    {
        $this->manager = new GroupManager(['important' => 'tests//data/group_manager_test/group_3']);
        $test = $this->makeTestCase('tests/data/group_manager_test/WinTest.php');
        $this->assertContains('important', $this->manager->groupsForTest($test));
    }

    public function testGroupsFromArrayOnWindows()
    {
        $this->manager = new GroupManager(['important' => ['tests\data\group_manager_test\WinTest.php']]);
        $test = $this->makeTestCase('tests/data/group_manager_test/WinTest.php');
        $this->assertContains('important', $this->manager->groupsForTest($test));
    }

    public function testGroupsByPattern()
    {
        $this->manager = new GroupManager(['group_*' => 'tests/data/group_manager_test/group_*']);
        $test1 = $this->makeTestCase('tests/data/group_manager_test/UserTest.php');
        $test2 = $this->makeTestCase('tests/data/group_manager_test/PostTest.php');
        $this->assertContains('group_1', $this->manager->groupsForTest($test1));
        $this->assertContains('group_2', $this->manager->groupsForTest($test2));
    }


    public function testGroupsByPatternWithMultipleDigits()
    {
        $this->manager = new GroupManager(['group_chunk_*' => 'tests/data/group_manager_test/group_chunk_*']);
        $test1 = $this->makeTestCase('tests/data/group_manager_test/UserTest.php');
        $test2 = $this->makeTestCase('tests/data/group_manager_test/PostTest.php');

        $this->assertContains('group_chunk_1_1', $this->manager->groupsForTest($test1));
        $this->assertContains('group_chunk_1_2', $this->manager->groupsForTest($test2));
    }

    public function testGroupsByDifferentPattern()
    {
        $this->manager = new GroupManager(['g_*' => 'tests/data/group_manager_test/group_*']);
        $test1 = $this->makeTestCase('tests/data/group_manager_test/UserTest.php');
        $test2 = $this->makeTestCase('tests/data/group_manager_test/PostTest.php');

        $this->assertContains('g_1', $this->manager->groupsForTest($test1));
        $this->assertContains('g_2', $this->manager->groupsForTest($test2));
    }

    public function testGroupsFileHandlesWhitespace()
    {
        $this->manager = new GroupManager(['whitespace_group_test' => 'tests/data/group_manager_test/whitespace_group_test']);
        $goodTest = $this->makeTestCase('tests/data/group_manager_test/UserTest.php');
        $badTest = $this->makeTestCase('');

        $this->assertContains('whitespace_group_test', $this->manager->groupsForTest($goodTest));
        $this->assertEmpty($this->manager->groupsForTest($badTest));
    }

    public function testLoadSpecificScenarioFromFile()
    {
        $this->manager = new GroupManager(['gherkinGroup1' => 'tests/data/group_manager_test/gherkinGroup1']);
        $loader = new GherkinLoader();
        $loader->loadTests(codecept_absolute_path('tests/data/refund.feature'));

        $test = $loader->getTests()[0];
        $this->assertContains('gherkinGroup1', $this->manager->groupsForTest($test));
    }

    public function testLoadSpecificScenarioWithMultibyteStringFromFile()
    {
        $this->manager = new GroupManager(['gherkinGroup2' => 'tests/data/group_manager_test/gherkinGroup2']);
        $loader = new GherkinLoader();
        $loader->loadTests(codecept_absolute_path('tests/data/refund2.feature'));

        $test = $loader->getTests()[0];
        $this->assertContains('gherkinGroup2', $this->manager->groupsForTest($test));
    }

    public function testThrowsExceptionIfDirectoryDoesNotExists()
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('tests/data/missing-directory');
        $this->expectExceptionMessage('does not exist');
        new GroupManager(['invalidGroup' => ['tests/data/missing-directory']]);
    }

    public function testThrowsExceptionIfDirectoryDoesNotExistsWithColonAndTestName()
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('tests/data/missing-directory');
        $this->expectExceptionMessage('does not exist');
        new GroupManager(['invalidGroup' => ['tests/data/missing-directory:testName']]);
    }

    public function testThrowsExceptionIfDirectoryInGroupFileDoesNotExists()
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('tests/data/missing-directory');
        $this->expectExceptionMessage('does not exist');
        new GroupManager(['important' => 'tests/data/group_manager_test/missing_directory']);
    }

    public function testDirectoryDoesNotMatchSiblingWithSamePrefix()
    {
        $root = sys_get_temp_dir() . '/' . uniqid('groups', true);
        $files = [$root . '/api/UserTest.php', $root . '/api_old/UserTest.php'];
        foreach ($files as $file) {
            mkdir(dirname($file), 0777, true);
            touch($file);
        }

        try {
            $this->manager = new GroupManager(['important' => [$root . '/api']]);
            [$test1, $test2] = array_map(function (string $file): TestCaseWrapper {
                $test = $this->makeTestCase('');
                $test->getMetadata()->setFilename($file);
                return $test;
            }, $files);

            $this->assertContains('important', $this->manager->groupsForTest($test1));
            $this->assertNotContains('important', $this->manager->groupsForTest($test2));
        } finally {
            foreach ($files as $file) {
                unlink($file);
                rmdir(dirname($file));
            }
            rmdir($root);
        }
    }

    public function testTestNameDoesNotMatchLongerTestName()
    {
        $this->manager = new GroupManager(['important' => ['tests/data/group_manager_test/UserTest.php:testName']]);
        $test1 = $this->makeTestCase('tests/data/group_manager_test/UserTest.php', 'testName');
        $test2 = $this->makeTestCase('tests/data/group_manager_test/UserTest.php', 'testNameIsTaken');
        $this->assertContains('important', $this->manager->groupsForTest($test1));
        $this->assertNotContains('important', $this->manager->groupsForTest($test2));
    }

    public function testScenarioOutlineTitleMatchesEveryExample()
    {
        $feature = tempnam(sys_get_temp_dir(), 'outline');
        file_put_contents($feature, <<<FEATURE
Feature: Refunds
  Scenario Outline: Refund item
    Given I have <item>

    Examples:
      | item   |
      | kettle |
      | oven   |

  Scenario: Refund item twice
    Given I have a kettle
FEATURE);

        try {
            $this->manager = new GroupManager(['important' => [$feature . ':Refund item']]);
            $loader = new GherkinLoader();
            $loader->loadTests($feature);
            [$kettle, $oven, $twice] = $loader->getTests();

            $this->assertContains('important', $this->manager->groupsForTest($kettle));
            $this->assertContains('important', $this->manager->groupsForTest($oven));
            $this->assertNotContains('important', $this->manager->groupsForTest($twice));
        } finally {
            unlink($feature);
        }
    }

    public function testScenarioTitleWithColonMatches()
    {
        $feature = tempnam(sys_get_temp_dir(), 'colon');
        file_put_contents($feature, <<<FEATURE
Feature: Login
  Scenario: Login: valid: user
    Given I have a kettle

  Scenario: Login: wrong password
    Given I have a kettle
FEATURE);

        try {
            $this->manager = new GroupManager(['important' => [$feature . ':Login: valid: user']]);
            $loader = new GherkinLoader();
            $loader->loadTests($feature);
            [$valid, $wrong] = $loader->getTests();

            $this->assertContains('important', $this->manager->groupsForTest($valid));
            $this->assertNotContains('important', $this->manager->groupsForTest($wrong));
        } finally {
            unlink($feature);
        }
    }

    protected function makeTestCase(string $file, string $name = ''): TestCaseWrapper
    {
        $testcase = new TestCaseWrapper(clone $this);

        $metadata = $testcase->getMetadata();
        $metadata->setName($name);
        $metadata->setFilename(codecept_root_dir() . $file);

        return $testcase;
    }
}

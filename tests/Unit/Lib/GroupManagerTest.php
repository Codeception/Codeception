<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use Codeception\Attribute\Group;
use Codeception\Exception\ConfigurationException;
use Codeception\Lib\GroupManager;
use Codeception\Test\Cest;
use Codeception\Test\Loader\Gherkin;
use Codeception\Test\Test;
use Codeception\Test\TestCaseWrapper;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\UnitTestCase;

final class GroupManagerTest extends UnitTestCase
{
    private const string FILE = 'tests/Unit/Lib/GroupManagerTest.php';

    private static function cest(int|string|null $index = null): Test
    {
        $test = new Cest(new GroupedCest(), 'buys', __FILE__);
        $test->getMetadata()->setIndex($index);
        return $test;
    }

    #[TestWith(['tests/Unit/Lib/GroupManagerTest.php', true])]
    #[TestWith(['tests/Unit/Lib', true])]
    #[TestWith(['tests//Unit/', true])]
    #[TestWith(['tests\Unit\Lib', true])]
    #[TestWith(['tests/Cli/../Unit/Lib', true])]
    #[TestWith(['tests/Unit/Util', false])]
    #[TestWith(['tests/Unit/Lib/GroupManagerTest.php:buys', true])]
    #[TestWith(['tests/Unit/Lib/GroupManagerTest.php:buy', true])]
    #[TestWith(['tests/Unit/Lib/GroupManagerTest.php:sells', false])]
    #[TestWith(['tests/Unit/Lib:buys', false])]
    public function testMatchesPaths(string $path, bool $isMember): void
    {
        $manager = new GroupManager(['shop' => [$path]]);
        self::assertSame($isMember ? ['own', 'shop'] : ['own'], $manager->groupsForTest(self::cest()));
    }

    #[TestWith([':buys#1', 1, true])]
    #[TestWith([':buys#1', 2, false])]
    #[TestWith([':buys@book', 'book', true])]
    #[TestWith([':buys', 2, true])]
    public function testMatchesExamples(string $name, int|string $index, bool $isMember): void
    {
        $manager = new GroupManager(['shop' => [self::FILE . $name]]);
        self::assertSame($isMember, in_array('shop', $manager->groupsForTest(self::cest($index)), true));
    }

    #[TestWith([':buys', ['buys']])]
    #[TestWith([':buy', ['buys', 'buysBooks']])]
    #[TestWith([':buysB', ['buysBooks']])]
    #[TestWith([':buysBook', ['buysBooks']])]
    public function testPrefersTheTestOfThatName(string $name, array $expected): void
    {
        $manager = new GroupManager(['shop' => [self::FILE . $name]]);
        $isMember = static fn(string $method) => in_array('shop', $manager->groupsForTest(new Cest(new GroupedCest(), $method, __FILE__)), true);
        self::assertSame($expected, array_values(array_filter(['buys', 'buysBooks'], $isMember)));
    }

    #[TestWith(['Login', [true, false]])]
    #[TestWith(['Log', [true, true]])]
    public function testPrefersTheScenarioOfThatName(string $name, array $expected): void
    {
        $file = $this->write('a.feature', "Feature: A\n Scenario: Login\n Scenario: Login with a wrong password\n");
        $loader = new Gherkin();
        $loader->loadTests($file);
        $manager = new GroupManager(['shop' => ["$file:$name"]]);
        self::assertSame($expected, array_map(static fn(Test $test) => $manager->groupsForTest($test) === ['shop'], $loader->getTests()));
    }

    public function testAsksTestsOfOtherFormatsForTheirNames(): void
    {
        $create = static function (string $name): TestCaseWrapper {
            $test = new class (new self('grouped')) extends TestCaseWrapper {
                public function isNextTo(string $name): bool
                {
                    return in_array($name, ['it sells', 'it sells books'], true);
                }
            };
            $test->getMetadata()->setName($name);
            return $test;
        };
        $manager = new GroupManager(['failed' => [self::FILE . ':it sells'], 'other' => [self::FILE . ':it se']]);
        self::assertSame(['unit', 'failed', 'other'], $manager->groupsForTest($create('it sells')));
        self::assertSame(['unit', 'other'], $manager->groupsForTest($create('it sells books')));
    }

    public function testMatchesScenarios(): void
    {
        $file = $this->write('a.feature', "Feature: A\n Scenario: Übung eins\n Scenario: zwei\n");
        $loader = new Gherkin();
        $loader->loadTests($file);
        $manager = new GroupManager(['shop' => $this->write('group', "$file:übung EINS")]);
        self::assertSame([['shop'], []], array_map($manager->groupsForTest(...), $loader->getTests()));
        $manager = new GroupManager(['whole' => ["$file:a"]]);
        self::assertSame([['whole'], ['whole']], array_map($manager->groupsForTest(...), $loader->getTests()));
    }

    public function testReadsFiles(): void
    {
        $directory = codecept_relative_path($this->directory());
        $this->write('part_1', self::FILE . "\n\n  tests/Unit/Util  \n");
        $this->write('part_2', "tests\\Unit\\Util\r\n");
        $this->write('part_empty');
        $manager = new GroupManager(['p*' => "$directory/part_*", 'failed' => "$directory/part_1", 'later' => "$directory/missing"]);
        self::assertSame(['own', 'p1', 'failed'], $manager->groupsForTest(self::cest()));
        self::assertSame(['p1', 'p2', 'failed'], array_keys($manager->toArray()));
        self::assertSame([self::slashes(codecept_root_dir('tests/Unit/Util'))], $manager->toArray()['p2']);
    }

    public function testKeepsWhatFollowsThePlaceholder(): void
    {
        $this->write('part_a.txt', self::FILE);
        self::assertSame(['x_a.txt', 'x_part_a.txt'], array_keys(new GroupManager(['x_*' => codecept_relative_path($this->directory()) . '/part_*.txt'])->toArray()));
    }

    public function testNoticesWhatIsMissing(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessageMatches('~tests/MissingCest.php.* in shop group does not exist~');
        new GroupManager(['shop' => ['tests/MissingCest.php:buys']]);
    }

    public function testNoticesWhatIsMissingInFiles(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessageMatches('~tests/missing.* in shop group does not exist~');
        new GroupManager(['shop' => $this->write('group', "tests/Unit\ntests/missing")]);
    }

    public function testKnowsGroupsOfPlainTestCases(): void
    {
        self::assertSame(['unit'], new GroupManager([])->groupsForTest(new self('grouped')));
    }

    #[Group('unit')]
    public function grouped(): void
    {
    }
}

#[Group('own')]
final class GroupedCest
{
    public function buys(): void
    {
    }

    public function buysBooks(): void
    {
    }

    public static function buysBook(): void
    {
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Test;

use Codeception\Exception\Failure;
use Codeception\Exception\Incomplete;
use Codeception\Exception\Skipped;
use Codeception\Internal\Helpers;
use Codeception\Internal\PhpUnit;
use Codeception\Internal\PhpUnitAccelerator;
use Codeception\Internal\Status;
use Codeception\Internal\TestCaseMethods;
use Codeception\Test\TestCaseWrapper;
use Codeception\Test\Unit;
use PHPUnit\Event\Facade;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PostCondition;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\IncompleteTest;
use PHPUnit\Framework\SelfDescribing;
use PHPUnit\Framework\SkippedTest;
use PHPUnit\Framework\TestCase;
use PHPUnit\TextUI\Configuration\Registry;
use Tests\Support\UnitTestCase;

final class PhpUnitTest extends UnitTestCase
{
    public function testUsesInternalsOfPhpunitInOnePlace(): void
    {
        $source = dirname(__DIR__, 3);
        $found = [];
        foreach ([$source . '/src', $source . '/ext'] as $directory) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
                preg_match_all('~\\\\?PHPUnit(?:\\\\+\w+)+~', (string) file_get_contents((string) $file), $matches);
                foreach (array_unique($matches[0]) as $name) {
                    $class = trim(preg_replace('~\\\\+~', '\\', $name) ?? '', '\\');
                    if ((class_exists($class) || interface_exists($class)) && str_contains((string) new \ReflectionClass($class)->getDocComment(), '@internal')) {
                        $found[basename((string) $file, '.php')][] = $class;
                    }
                }
            }
        }
        unset($found['PhpUnit'], $found['PhpUnitAccelerator']);
        ksort($found);
        self::assertSame([
            'Descriptor' => [SelfDescribing::class],
            'Failure' => [AssertionFailedError::class],
            'Incomplete' => [IncompleteTest::class],
            'KnownToPhpUnit' => [SelfDescribing::class],
            'Skipped' => [SkippedTest::class],
        ], $found);
    }

    #[TestWith([Fitting::class, true])]
    #[TestWith([WithReference::class, false])]
    #[TestWith([WithResult::class, false])]
    #[TestWith([WithStatic::class, false])]
    #[TestWith([WithParent::class, false])]
    #[TestWith([WithProperty::class, false])]
    #[TestWith([WithMagic::class, false])]
    public function testReplacesOnlyInterfacesThatItUnderstands(string $interface, bool $isReplaced): void
    {
        $silent = new \ReflectionMethod(PhpUnitAccelerator::class, 'silent')->invoke(null, new \ReflectionClass($interface));
        self::assertSame($isReplaced, $silent instanceof $interface);
        $silent instanceof Fitting && $silent->tell('it', 5);
    }

    public function testLeavesARunOfPhpunitAlone(): void
    {
        $before = [Registry::get(), Facade::emitter()];
        PhpUnit::prepare();
        self::assertSame($before, [Registry::get(), Facade::emitter()]);
    }

    public function testKnowsTheExceptionsOfPhpunitAndItsOwn(): void
    {
        $skipped = PhpUnit::skipped('later');
        self::assertSame([Status::Skipped, 'later'], [Status::of($skipped), $skipped->getMessage()]);
        self::assertSame(Status::Incomplete, Status::of(PhpUnit::incomplete('todo')));
        self::assertSame([Status::Skipped, Status::Incomplete, Status::Failure], array_map(Status::of(...), [new Skipped(), new Incomplete(), new Failure()]));
        self::assertInstanceOf(SkippedTest::class, new Skipped());
        self::assertInstanceOf(IncompleteTest::class, new Incomplete());
        self::assertSame(Status::Error, Status::of(new \LogicException()));
    }

    public function testCreatesHelpersOfTheConsoleWhenTheyAreNeeded(): void
    {
        $names = ['formatter', 'debug_formatter', 'process', 'question'];
        $helpers = new Helpers();
        self::assertSame(array_fill(0, 4, true), array_map($helpers->has(...), $names));
        $helpers->skipDefaultsOnce();
        self::assertSame([], iterator_to_array($helpers));
        self::assertSame($names, array_keys(iterator_to_array($helpers)));
        self::assertSame($helpers->get('question'), $helpers->get('question'));
    }

    public function testFindsMethodsOfTestCases(): void
    {
        foreach ([PlainTest::class, HooksTest::class, ChildTest::class, OverridingTest::class] as $class) {
            $expected = array_filter(new \ReflectionClass($class)->getMethods(), static fn(\ReflectionMethod $method) => !is_a(TestCase::class, $method->class, true));
            self::assertSame(array_column($expected, 'name'), array_column(TestCaseMethods::of($class), 'name'));
        }
        self::assertSame(['testIt', 'testMarked'], TestCaseMethods::publicNamesOf(HooksTest::class));
    }

    public function testCreatesTestCasesWhenTheyAreNeeded(): void
    {
        [$first, $second] = TestCaseWrapper::ofMethod(new \ReflectionClass(ActorTest::class), 'testMarked', ['group' => ['a']], ['x' => [1], 'y' => [2]]);
        self::assertSame([ActorTest::class, ActorTest::class . ':testMarked', 'x', ['a']], [$first->className(), $first->getSignature(), $first->getMetadata()->getIndex(), $first->getMetadata()->getGroups()]);
        self::assertSame([[1], 'x', [2], 'y'], [$first->getTestCase()->providedData(), $first->getTestCase()->dataName(), $second->getTestCase()->providedData(), $second->getTestCase()->dataName()]);
        self::assertSame($first->getTestCase(), $first->getTestCase());
        self::assertInstanceOf(Unit::class, $case = $first->getTestCase());
        self::assertSame($first->getMetadata(), $case->getMetadata());
        self::assertNotSame($first->getMetadata(), $second->getMetadata());
        self::assertSame($case->getScenario(), $first->getScenario());
    }
}

interface Fitting
{
    public function tell(string $text, int ...$numbers): void;
}

interface WithReference
{
    public function tell(string &$text): void;
}

interface WithResult
{
    public function tell(): string;
}

interface WithParent extends \Countable
{
}

interface WithProperty
{
    public string $name { get; }
}

interface WithMagic
{
    public function __clone(): void;
}

interface WithStatic
{
    public static function tell(): void;
}

final class PlainTest extends TestCase
{
    public function testIt(): void
    {
    }
}

#[Group('all')]
class HooksTest extends TestCase
{
    protected function setUp(): void
    {
    }

    public function testIt(): void
    {
    }

    #[Group('marked')]
    public function testMarked(): void
    {
    }

    #[Before(-5)]
    protected function early(): void
    {
    }

    #[After(3)]
    protected function late(): void
    {
    }

    #[PostCondition]
    protected function checked(): void
    {
    }

    private function hidden(): void
    {
    }
}

final class ChildTest extends HooksTest
{
    protected function late(): void
    {
    }
}

class ActorTest extends Unit
{
    protected function tearDown(): void
    {
        parent::tearDown();
    }

    #[Group('marked')]
    public function testMarked(): void
    {
    }
}

final class OverridingTest extends ActorTest
{
    protected function _codeceptSetUp(): void
    {
    }

    #[After]
    protected function cleans(): void
    {
    }
}

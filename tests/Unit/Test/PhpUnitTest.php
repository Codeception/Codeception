<?php

declare(strict_types=1);

namespace Tests\Unit\Test;

use Codeception\Internal\Helpers;
use Codeception\Internal\PhpUnit;
use Codeception\Internal\TestCaseMethods;
use Codeception\Test\TestCaseWrapper;
use Codeception\Test\Unit;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Code\TestMethodBuilder;
use PHPUnit\Event\Facade;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PostCondition;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\DeprecationCollector\Facade as DeprecationCollector;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Configuration\Registry;
use Tests\Support\UnitTestCase;

final class PhpUnitTest extends UnitTestCase
{
    #[TestWith([null])]
    #[TestWith([[1, 'b']])]
    public function testDescribesTestsForEventsLikePhpunit(?array $data): void
    {
        $case = new HooksTest('testMarked');
        $data === null || $case->setData('some set', $data);
        $expected = TestMethodBuilder::fromTestCase($case);
        $description = new \ReflectionMethod(PhpUnit::class, 'describe')->invoke(null, $case);
        $identity = static fn(TestMethod $test) => [$test->id(), $test->file(), $test->line(), $test->testDox()->prettifiedMethodName(), $test->metadata()->count()];
        self::assertSame($identity($expected), $identity($description));
    }

    public function testKnowsWherePhpunitKeepsTheDescription(): void
    {
        self::assertSame(TestMethod::class, new \ReflectionProperty(TestCase::class, 'testValueObjectForEvents')->getType()?->getName());
    }

    public function testBuildsTheConfigurationWhenItIsNeeded(): void
    {
        $registry = new \ReflectionClass(Registry::class);
        $original = Registry::get();
        $class = new \ReflectionClass(Configuration::class);
        $facades = array_map(static fn(string $name) => new \ReflectionClass($name), [Facade::class, DeprecationCollector::class]);
        $states = array_map(static fn(\ReflectionClass $facade) => $facade->getStaticProperties(), $facades);
        $emitter = $facades[0]->hasProperty('emitter') ? new \ReflectionProperty(Facade::class, 'emitter') : null;
        $events = Facade::emitter();
        try {
            PhpUnit::prepare();
            $configuration = Registry::get();
            self::assertTrue($class->isUninitializedLazyObject($configuration));
            $registry->setStaticPropertyValue('instance', $original);
            self::assertFalse($configuration->backupGlobals());
            self::assertFalse($class->isUninitializedLazyObject($configuration));
            self::assertSame($original, Registry::get());
        } finally {
            $registry->setStaticPropertyValue('instance', $original);
            foreach ($facades as $i => $facade) {
                array_map($facade->setStaticPropertyValue(...), array_keys($states[$i]), $states[$i]);
            }
            $emitter?->setValue($states[0]['instance'], $events);
        }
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

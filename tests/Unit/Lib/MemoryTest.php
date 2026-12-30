<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use Codeception\Internal\Memory;
use Codeception\Scenario;
use Codeception\Step;
use Codeception\Step\Argument\FormattedOutput;
use Codeception\Step\Argument\PasswordArgument;
use Codeception\Test\Cept;
use Codeception\Test\TestCaseWrapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Constraint\IsIdentical;
use PHPUnit\Framework\Constraint\LogicalNot;
use Tests\Support\UnitTestCase;

final class MemoryTest extends UnitTestCase
{
    public static function arguments(): iterable
    {
        $nested = ['bottom' => new \ArrayObject()];
        for ($i = 0; $i < 10; $i++) {
            $nested = [$nested, 'n' => $i, 'date' => new \DateTimeImmutable()];
        }
        $endless = ['x' => 1];
        $endless['self'] = &$endless;
        yield 'text' => ["it's\n\"here\" ü \xff A\\B"];
        yield 'long text' => [str_repeat('"ä\\', 1000)];
        yield 'numbers' => [[1, 1.0, 0.1 + 0.2, 1e100, -0.0, NAN]];
        yield 'infinite number' => [INF];
        yield 'nothing' => [null];
        yield 'list' => [[true, null, [], [[]], ['a' => 1, 5 => '']]];
        yield 'object' => [new \ArrayObject([1])];
        yield 'anonymous object' => [new class implements \Countable {
            public function count(): int
            {
                return 0;
            }
        }];
        yield 'objects in lists' => [[new \stdClass(), 'a\b' => ['x' => new \SplStack(), 'y' => ['text', new PasswordArgument('secret')]]]];
        yield 'deep list' => [$nested];
        yield 'endless list' => [$endless];
        yield 'closure' => [static fn() => 1];
        yield 'callable' => [[new \ArrayObject(), 'count']];
        yield 'formatted output' => [new class implements FormattedOutput {
            public function getOutput(): string
            {
                return 'a "b"';
            }
        }];
        yield 'password' => [new PasswordArgument('secret')];
        yield 'sensitive value' => [new \SensitiveParameterValue('secret')];
        yield 'enumeration' => [[\RoundingMode::HalfEven, \RoundingMode::HalfOdd]];
        yield 'mocks' => [[self::createStub(\ArrayObject::class), self::createStub(\Countable::class)]];
        yield 'resource' => [[STDIN]];
    }

    private static function texts(Step $step): array
    {
        return [
            array_map($step->getArgumentsAsString(...), [0, 5, 40, 200, PHP_INT_MAX]),
            array_map($step->getHumanizedArguments(...), [0, 200]),
            array_map($step->toString(...), [1, 200, 5000]),
            array_map($step->getPhpCode(...), [10, 200, 5000]),
            [(string) $step, $step->getHtml(), $step->getSentence(), $step->getHumanizedAction(), $step->getHumanizedActionWithoutArguments(), count($step->getArguments())],
        ];
    }

    private function scenario(Step ...$steps): Scenario
    {
        $scenario = new Scenario(new Cept('Shop', 'ShopCept.php'));
        array_map($scenario->addStep(...), $steps);
        return $scenario;
    }

    #[DataProvider('arguments')]
    public function testStepsReadTheSame(mixed $argument): void
    {
        $arguments = [$argument, 'name' => 'x', new \ArrayObject(), $argument];
        $steps = [
            new Step\Action('fillField', $arguments),
            new Step\Assertion('dontSee', $arguments),
            new Step\Condition('amOnPage', $arguments),
            new Step\ConditionalAssertion('dontSee', $arguments),
            new Step\Retry('see', $arguments, 1, 1),
            new Step\TryTo('see', $arguments),
            new Step\Executor(static fn() => $argument),
            new Step\Comment('note'),
            new Step\Meta('signIn', $arguments, 'Page'),
            new Step\Meta('I am "here"', [], 'Given', isSentence: true),
            $child = new Step\Action('see', [$argument]),
        ];
        $child->setMetaStep(new Step\Meta('signOut', $arguments, 'Page'));
        $texts = array_map(self::texts(...), [...$steps, $child->getMetaStep()]);
        Memory::releaseSteps($scenario = $this->scenario(...$steps));
        self::assertSame($steps, $scenario->getSteps());
        self::assertSame($texts, array_map(self::texts(...), [...$steps, $child->getMetaStep()]));
        self::assertNotContains('secret', $child->getArguments());
    }

    public function testArgumentsAreFreed(): void
    {
        $objects = array_map(static fn() => new \ArrayObject(), range(0, 4));
        $references = array_map(\WeakReference::create(...), $objects);
        $child = new Step\Action('see', [$objects[2]]);
        $child->setMetaStep(new Step\Meta('signIn', [$objects[3]]));
        $scenario = $this->scenario(new Step\Action('see', [$objects[0], ['a' => [$objects[1]]]]), $child, new Step\Executor(static fn() => $objects[4]));
        $list = ['kept' => &$objects[0]];
        $scenario->addStep(new Step\Action('have', [$list]));
        unset($child);
        Memory::releaseSteps($scenario);
        self::assertInstanceOf(\ArrayObject::class, $list['kept'], 'Values of the test itself must not change');
        unset($objects, $list);
        self::assertSame([null, null, null, null, null], array_map(static fn(\WeakReference $reference) => $reference->get(), $references));
        self::assertSame(['ArrayObject', ['a' => ['ArrayObject']]], $scenario->getSteps()[0]->getArguments());
    }

    public function testObjectsWithATextAreFreedWithoutAskingForIt(): void
    {
        $text = new class implements \Stringable {
            public function __toString(): string
            {
                throw new \RuntimeException('asked');
            }
        };
        $type = get_debug_type($text);
        $reference = \WeakReference::create($text);
        $password = new PasswordArgument('secret');
        $scenario = $this->scenario($step = new Step\Action('see', [$text, ['a' => ['b' => $text]], $password]));
        $step->setMetaStep(new Step\Meta('signIn', [$text]));
        unset($text);
        Memory::releaseSteps($scenario);
        self::assertNull($reference->get());
        self::assertSame([$type, ['a' => ['b' => $type]], $password], $step->getArguments());
        self::assertSame([$type], $step->getMetaStep()->getArguments());
    }

    public function testConstraintsAreFreedWithTheirObjects(): void
    {
        $object = new \ArrayObject();
        $reference = \WeakReference::create($object);
        $scenario = $this->scenario($step = new Step\Assertion('assertThat', [5, self::logicalNot(self::equalTo($object)), [self::identicalTo($object)]]));
        unset($object);
        Memory::releaseSteps($scenario);
        self::assertNull($reference->get());
        self::assertSame([5, LogicalNot::class, [IsIdentical::class]], $step->getArguments());
    }

    public function testStubsWithATextAreNamedByWhatTheyStubWithoutAskingForIt(): void
    {
        $stub = self::createStub(\Stringable::class);
        $stub->method('__toString')->willThrowException(new \RuntimeException('asked'));
        $scenario = $this->scenario($step = new Step\Action('see', [$stub, [self::createStub(\Exception::class)]]));
        Memory::releaseSteps($scenario);
        self::assertSame([\Stringable::class, [\Exception::class]], $step->getArguments());
    }

    public function testStepsOfProjectsKeepTheirArguments(): void
    {
        $step = new class ('see', [new \ArrayObject()]) extends Step\Action {
        };
        Memory::releaseSteps($this->scenario($step));
        self::assertInstanceOf(\ArrayObject::class, $step->getArguments()[0]);
    }

    public function testTestCasesAreFreed(): void
    {
        $case = new class ('testNothing') extends \Codeception\Test\Unit {
            public ?object $fixture = null;

            public function testNothing(int $number): void
            {
                $this->fixture = new \ArrayObject();
                $this->getScenario()->addStep(new Step\Action('see', [$this->fixture]));
                $this->addToAssertionCount($number);
            }
        };
        $case->setData('five', [5]);
        $test = new TestCaseWrapper($case);
        $case->testNothing(5);
        $reference = \WeakReference::create($case->fixture);
        $describe = static fn() => [$test->getSignature(), $test->toString(), $test->getReportFields(), $test->getOutput(), $test->getTestCase()->numberOfAssertionsPerformed(), $test->getTestCase()->getMetadata(), $test->getTestCase()->providedData(), array_map(strval(...), $test->getScenario()->getSteps())];
        $before = $describe();
        new Memory()->release($test, []);
        unset($case);
        self::assertNull($reference->get());
        self::assertEquals($before, $describe());
        self::assertSame([null, []], [$test->getTestCase()->fixture, $test->getMetadata()->getReports()]);
    }
}

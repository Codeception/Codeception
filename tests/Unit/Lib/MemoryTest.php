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
        yield 'text object' => [new Step\Action('see', ['"x"'])];
        yield 'formatted output' => [new class implements FormattedOutput {
            public function getOutput(): string
            {
                return 'a "b"';
            }
        }];
        yield 'password' => [new PasswordArgument('secret')];
        yield 'sensitive value' => [new \SensitiveParameterValue('secret')];
        yield 'enumeration' => [[\RoundingMode::HalfEven, \RoundingMode::HalfOdd]];
        yield 'constraint' => [self::equalTo(new \ArrayObject())];
        yield 'mocks' => [[self::createStub(\ArrayObject::class), self::createStub(\Countable::class), self::createStub(\Stringable::class)]];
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

    public static function argumentsWithSettings(): iterable
    {
        foreach (self::arguments() as $name => [$argument]) {
            yield $name => [$argument, false];
            yield "$name, releasing texts" => [$argument, true];
        }
    }

    private static function text(string $text): \Stringable
    {
        return new class ($text) implements \Stringable {
            public array $data;

            public function __construct(private readonly string $text)
            {
                $this->data = range(1, 1000);
            }

            public function __toString(): string
            {
                return $this->text;
            }
        };
    }

    #[DataProvider('argumentsWithSettings')]
    public function testStepsReadTheSame(mixed $argument, bool $releasesStringables): void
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
        Memory::releaseSteps($scenario = $this->scenario(...$steps), $releasesStringables);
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

    public function testTextsStayByDefault(): void
    {
        $text = self::text('42');
        Memory::releaseSteps($scenario = $this->scenario(new Step\Action('see', [$text, ['server' => $text]])));
        self::assertSame([$text, ['server' => $text]], $scenario->getSteps()[0]->getArguments());
    }

    public function testTextsAreFreedIfAsked(): void
    {
        $texts = [self::text('42'), self::text('43')];
        $references = array_map(\WeakReference::create(...), $texts);
        $password = new PasswordArgument('secret');
        $scenario = $this->scenario(new Step\Action('see', [$texts[0], ['a' => ['server' => $texts[1]]], $password]));
        Memory::releaseSteps($scenario, true);
        unset($texts);
        self::assertSame([null, null], array_map(static fn(\WeakReference $reference) => $reference->get(), $references));
        self::assertSame(['42', ['a' => ['server' => '43']], $password], $scenario->getSteps()[0]->getArguments());
    }

    public function testTextsThatFailAreReplacedByTheirClass(): void
    {
        $failing = new class implements \Stringable {
            public function __toString(): string
            {
                throw new \RuntimeException('no text');
            }
        };
        $type = get_debug_type($failing);
        $test = new Cept('Shop', 'ShopCept.php');
        $test->getScenario()->addStep(new Step\Action('see', [$failing, [$failing], self::text('42')]));
        $memory = new Memory(true);
        $memory->release($test, []);
        self::assertNull($memory->failure);
        self::assertSame([$type, [$type], '42'], $test->getScenario()->getSteps()[0]->getArguments());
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

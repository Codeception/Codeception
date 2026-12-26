<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Exception\ConditionalAssertionFailed;
use Codeception\Module;
use Codeception\Step;
use Codeception\Step\Action;
use Codeception\Step\Comment;
use Codeception\Step\ConditionalAssertion;
use Codeception\Step\Executor;
use Codeception\Step\Meta;
use Codeception\Step\Retry;
use Codeception\Step\TryTo;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\UnitTestCase;

final class StepTest extends UnitTestCase
{
    public static function sentences(): iterable
    {
        yield 'words' => [new Action('seeInDatabase', ['users']), 'I see in database "users"'];
        yield 'no arguments' => [new Action('submit'), 'I submit '];
        yield 'negation' => [new Action('dontSee', ['x']), 'I don\'t see "x"'];
        yield 'conditional' => [new ConditionalAssertion('dontSee', ['x']), 'I can\'t see "x"'];
        yield 'abbreviation' => [new Action('sendHTTPRequest'), 'I send http request '];
        yield 'comment' => [new Comment('I expect that'), 'I expect that'];
        yield 'page object' => [new Meta('signIn', ['davert'], 'Page\Login'), 'Page\Login: sign in "davert"'];
        yield 'step object' => [new Meta('signIn', ['davert']), 'I sign in "davert"'];
        yield 'step of a feature' => [new Meta('The User signs in', [], 'Given', isSentence: true), 'Given The User signs in'];
        yield 'step of a feature in one word' => [new Meta('PayeTout', [], 'Quand', isSentence: true), 'Quand PayeTout'];
    }

    public function testWritesNegationsAsText(): void
    {
        self::assertSame('don\'t see "x"', (string) new Action('dontSee', ['x']));
        self::assertSame('cant see "x"', (string) new ConditionalAssertion('dontSee', ['x']));
        self::assertSame('accept popup ', (string) new Action('acceptPopup'));
        self::assertSame('see übung ', (string) new Action('seeÜbung'));
    }

    #[DataProvider('sentences')]
    public function testReadsAsSentence(Step $step, string $expected): void
    {
        self::assertSame(rtrim($expected), rtrim($step->getSentence()));
    }

    public static function arguments(): iterable
    {
        yield 'none' => [[], ''];
        yield 'scalars' => [['a', 1, 1.5, true, null], '"a",1,1.5,true,null'];
        yield 'arrays' => [[['a' => [1, 2]], []], '{"a":[1,2]},[]'];
        yield 'names of arguments are irrelevant' => [['text' => 'a'], '"a"'];
        yield 'slashes and unicode' => [['http://a.b/ü', 'A\B'], '"http://a.b/ü","A\B"'];
        yield 'binary' => [["\xff"], "\"\u{fffd}\""];
        yield 'object' => [[new \ArrayObject()], '"ArrayObject"'];
        yield 'object without a name' => [[new class implements \Countable {
            public function count(): int
            {
                return 0;
            }
        }], '"Countable@anonymous"'];
        yield 'text object' => [[new Action('see', ['x'])], '"see "x""'];
        yield 'enumeration' => [[\RoundingMode::HalfEven], '"RoundingMode::HalfEven"'];
        yield 'closure in an array' => [[['wait' => static fn() => 1]], '{"wait":"Closure"}'];
        yield 'callable' => [[[new \ArrayObject(), 'count']], '["ArrayObject","count"]'];
        yield 'mock in an array' => [[[self::createStub(\ArrayObject::class)]], '["ArrayObject"]'];
        yield 'backslashes in an array' => [[['C:\path\to']], '["C:\path\to"]'];
        yield 'quotes and line breaks' => [["it's\nhere"], '"it\'s\nhere"'];
        yield 'constraint' => [[self::equalTo(5)], '"is equal to 5"'];
    }

    #[DataProvider('arguments')]
    public function testDescribesArguments(array $arguments, string $expected): void
    {
        self::assertSame($expected, new Action('see', $arguments)->getArgumentsAsString());
    }

    public function testDescribesResourcesAndMocks(): void
    {
        self::assertStringStartsWith('"Resource id #', new Action('see', [STDIN])->getArgumentsAsString());
        self::assertSame('"ArrayObject"', new Action('see', [self::createStub(\ArrayObject::class)])->getArgumentsAsString());
    }

    #[TestWith([['short', 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'], 30, '"short","aaaaaaaaaaaaaaaaa..."'])]
    #[TestWith([['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 1], 20, '"aaaaaaaaaaaaa...",1'])]
    #[TestWith([['aaaaaaaaaaaaaaaaaaaa', 'bbbbbbbbbbbbbbbbbbbb'], 21, '"aaaaa...","bbbbb..."'])]
    #[TestWith([['ääääääääääääääääääääää'], 10, '"äääää..."'])]
    #[TestWith([[[1111, 2222, 3333]], 10, '[1111,2...'])]
    public function testShortensTheLongestArguments(array $arguments, int $length, string $expected): void
    {
        $text = new Action('see', $arguments)->getArgumentsAsString($length);
        self::assertSame($expected, $text);
        self::assertLessThanOrEqual($length, mb_strlen($text));
    }

    public function testLimitsTheWholeText(): void
    {
        self::assertSame('fill field "' . str_repeat('a', 9) . '...","' . str_repeat('b', 9) . '..."', new Action('fillField', [str_repeat('a', 50), str_repeat('b', 50)])->toString(40));
        self::assertSame('see "..."', new Action('see', [str_repeat('a', 300)])->toString(4));
        self::assertStringContainsString(str_repeat('a', 300), new Action('see', [str_repeat('a', 300)])->getHtml());
    }

    public static function code(): iterable
    {
        yield 'action' => [new Action('see', ['x', 1]), '$I->see("x",1)'];
        yield 'conditional' => [new ConditionalAssertion('see', ['x']), '$I->canSee("x")'];
        yield 'comment' => [new Comment('note'), '// note'];
        yield 'step of a feature' => [new Meta('User signs in', [], 'When', isSentence: true), 'When User signs in'];
        yield 'step object' => [new Meta('signIn', ['x']), '$I->signIn("x")'];
    }

    #[DataProvider('code')]
    public function testReadsAsCode(Step $step, string $expected): void
    {
        self::assertSame($expected, $step->getPhpCode(Step::DEFAULT_MAX_LENGTH));
    }

    #[TestWith([['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'], 30, '$I->fillField("aaaaaaaaaa...")'])]
    #[TestWith([['a', 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', 'c'], 40, '$I->fillField("a","bbbbbbbbbbbb...","c")'])]
    public function testLimitsTheWholeCode(array $arguments, int $length, string $expected): void
    {
        $code = new Action('fillField', $arguments)->getPhpCode($length);
        self::assertSame($expected, $code);
        self::assertSame($length, mb_strlen($code));
    }

    public static function html(): iterable
    {
        yield 'action' => [new Action('see', ['<b>']), 'I see <span style="color: #732E81">&quot;&lt;b&gt;&quot;</span>'];
        yield 'no arguments' => [new Action('dontSeeErrors'), 'I don&#039;t see errors'];
        yield 'comment' => [new Comment('a < b'), 'a &lt; b'];
        yield 'step of a feature' => [new Meta('Price < 5', [], 'Then', isSentence: true), 'Then Price &lt; 5'];
        yield 'step object' => [new Meta('signIn'), 'I sign in'];
    }

    #[DataProvider('html')]
    public function testReadsAsHtml(Step $step, string $expected): void
    {
        self::assertSame($expected, $step->getHtml());
    }

    public function testKnowsItsPlace(): void
    {
        $step = new Action('see');
        self::assertSame([null, null, null], [$step->getLocation(), $step->getFilePath(), $step->getLineNumber()]);
        $step->setLocation(codecept_root_dir('tests/ACest.php'), 5);
        self::assertSame(['tests/ACest.php:5', 'tests/ACest.php', 5], [$step->getLocation(), $step->getFilePath(), $step->getLineNumber()]);
        self::assertSame(['Action', 'see', []], [$step->getName(), $step->getAction(), $step->getArguments()]);
    }

    private function perform(Step $step, int $failures = 0): mixed
    {
        $container = self::container();
        $container->create('\\' . FlakyModule::class);
        FlakyModule::$failures = $failures;
        return $step->run($container);
    }

    public function testDelegatesToTheModule(): void
    {
        self::assertSame('OK pressed', $this->perform(new Action('press', ['OK'])));
        self::assertNull(new Action('press')->run());
        $this->expectExceptionMessage("Action 'fly' can't be called");
        $this->perform(new Action('fly'));
    }

    public function testRepeatsUntilItSucceeds(): void
    {
        self::assertSame('OK pressed', $this->perform($step = new Retry('press', ['OK'], 2, 0), 2));
        self::assertFalse($step->hasFailed());
        $this->expectException(AssertionFailedError::class);
        $this->perform(new Retry('press', ['OK'], 2, 0), 3);
    }

    public function testTellsWhetherItSucceeded(): void
    {
        self::assertTrue($this->perform(new TryTo('press', ['OK'])));
        self::assertFalse($this->perform($step = new TryTo('press', ['OK']), 1));
        self::assertFalse($step->hasFailed());
        self::assertFalse($this->perform(new TryTo('fly')));
    }

    public function testLetsTheTestGoOn(): void
    {
        self::assertSame('OK pressed', $this->perform(new ConditionalAssertion('press', ['OK'])));
        try {
            $this->perform(new ConditionalAssertion('press', ['OK']), 1);
            self::fail('The failure should be reported');
        } catch (ConditionalAssertionFailed $e) {
            self::assertSame('OK is stuck', $e->getPrevious()->getMessage());
        }
    }

    public function testExecutesCode(): void
    {
        self::assertSame(5, new Executor(static fn() => 5)->run());
        self::assertSame('execute callable function', trim((string) new Executor(static fn() => 5)));
    }
}

final class FlakyModule extends Module
{
    public static int $failures = 0;

    public function press(string $button): string
    {
        self::$failures-- > 0 && $this->fail("$button is stuck");
        return "$button pressed";
    }
}

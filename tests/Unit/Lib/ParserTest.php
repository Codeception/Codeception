<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use Codeception\Exception\ConfigurationException;
use Codeception\Exception\TestParseException;
use Codeception\Lib\Parser;
use Codeception\Scenario;
use Codeception\Step;
use Codeception\Test\Cept;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\UnitTestCase;

final class ParserTest extends UnitTestCase
{
    private static function parse(string $code, string $method): Scenario
    {
        $test = new Cept('Login', 'LoginCept.php');
        $parser = new Parser($scenario = new Scenario($test), $test->getMetadata());
        $parser->$method($code);
        return $scenario;
    }

    #[TestWith(["\$I->wantTo('sign in');", 'sign in'])]
    #[TestWith(['$I->wantTo( "sign in" );', 'sign in'])]
    #[TestWith(["\$I->wantToTest('login');", 'test login'])]
    #[TestWith(["\$I->wantTo('see it\\'s \"open\"');", 'see it\\\'s "open"'])]
    #[TestWith(["\$I = new Tester(\$scenario);\n\$I->wantTo('sign in');\n\$I->see('x');", 'sign in'])]
    #[TestWith(["// \$I->wantTo('old');\n/* \$I->wantTo('older'); */\n\$I->wantTo('new');", 'new'])]
    #[TestWith(["\$I->see('x');", ''])]
    public function testFindsTheFeature(string $code, string $expected): void
    {
        self::assertSame($expected, self::parse($code, 'parseFeature')->getFeature());
    }

    public function testReadsOptions(): void
    {
        $scenario = self::parse("<?php\n// @group fast\n// @group web\n/**\n * @env chrome\n * @skip not yet\n */\n", 'parseScenarioOptions');
        self::assertSame(['fast', 'web'], $scenario->getGroups());
        self::assertSame([['chrome'], 'not yet'], [$scenario->getMetadata()->getEnv(), $scenario->getMetadata()->getSkip()]);
    }

    #[TestWith(['// @incomplete not ready'])]
    #[TestWith(['/** @skip */'])]
    public function testReadsReasonsNotToRun(string $code): void
    {
        self::assertTrue(self::parse("<?php\n$code", 'parseScenarioOptions')->getMetadata()->isBlocked());
    }

    public static function code(): iterable
    {
        yield 'actions' => ["\$I->amOnPage('/');\n\$I->see('Hello, \"you\"', '#title');", ['I am on page "/"', 'I see "Hello, "you"","#title"']];
        yield 'expressions are shown as written' => ['$I->fillField($field, [1, f(2)]);', ['I fill field "$field","[1, f(2)]"']];
        yield 'result is used' => ['$a = $I->grabText(\'a\');', ['I grab text "a"']];
        yield 'comments' => ["\$I->expect('it works');\n\$I->amGoingTo('try');\n\$I->am('user');\n\$I->comment('note');", ['I expect it works', 'I am going to try', 'As a user', 'note']];
        yield 'title is no step' => ["\$I->wantTo('sign in');", []];
        yield 'other objects' => ['$page->open(); $I->see("a");', ['I see "a"']];
        yield 'commented out' => ["// \$I->see('a');\n\$I->see('b');", ['I see "b"']];
        yield 'friend' => ["\$nick->does(function (Tester \$I) { \$I->see('a'); });\n\$I->see('b');", ['nick does', 'I see "a"', 'back to me', 'I see "b"']];
    }

    #[DataProvider('code')]
    public function testFindsSteps(string $code, array $expected): void
    {
        self::assertSame($expected, array_map(static fn(Step $step) => $step->getSentence(), self::parse($code, 'parseSteps')->getSteps()));
    }

    public static function files(): iterable
    {
        yield 'none' => ['<?php function a() {}', []];
        yield 'several' => ['<?php class A {} final class B extends A {}', ['A', 'B']];
        yield 'namespaces' => ['<?php namespace X\Y; class A {} namespace Z; class B {}', ['X\Y\A', 'Z\B']];
        yield 'braces' => ['<?php namespace X { class A {} } namespace { class B {} }', ['X\A', 'B']];
        yield 'things that only look like classes' => ['<?php class A { function f() { return [B::class, new class {}, new #[A] class {}, new readonly class {}, f(class: 1), "class C", $a->class]; } } // class D', ['A']];
        yield 'other declarations' => ['<?php interface I {} trait T {} enum E {} abstract class A {}', ['A']];
    }

    #[DataProvider('files')]
    public function testFindsClasses(string $code, array $expected): void
    {
        self::assertSame($expected, Parser::getClassesFromFile($this->write('classes.php', $code)));
    }

    public static function loadedFiles(): iterable
    {
        yield 'usual notation' => ["\n\nnamespace X\\Y;\n\nclass %1\$sA\n{\n}\n\nabstract class %1\$sB extends %1\$sA2 {}\nclass %1\$sA2 {}\n", ['X\Y\%sA', 'X\Y\%sB', 'X\Y\%sA2']];
        yield 'text at the beginning of a line' => ["\nclass %1\$sC\n{\n    const A = '\nclass %1\$sD {}\n';\n}\n/*\nclass %1\$sE {}\n*/\n", ['%sC']];
        yield 'another declaration in a line' => ["\nclass %1\$sF {} class %1\$sG {}\n", ['%sF', '%sG']];
        yield 'braces' => ["\nnamespace X {\nclass %1\$sH {}\n}\nnamespace Y {\nclass %1\$sH {}\n}\n", ['X\%sH', 'Y\%sH']];
        yield 'condition' => ["\nif (true) {\n    class %1\$sI {}\n} else {\n    class %1\$sJ {}\n}\n", ['%sI', '%sJ']];
        yield 'comments between words' => ["\nclass /* a */ %1\$sK {}\nclass // b\n%1\$sL {}\nfinal\nclass\n%1\$sM {}\n", ['%sK', '%sL', '%sM']];
        yield 'attribute' => ["\n#[A] final class %1\$sN {}\n#[A]\nfinal readonly class %1\$sO {}\n", ['%sN', '%sO']];
        yield 'anonymous ones' => ["\nclass %1\$sP { function a() { return [new class extends %1\$sP {}, new class {}, new class implements Countable { function count(): int { return 1; } }]; } }\n", ['%sP']];
        yield 'line breaks of Windows' => ["\r\nnamespace Z;\r\n\r\nclass %1\$sQ\r\n{\r\n}\r\n", ['Z\%sQ']];
        yield 'operator' => ["\nnamespace Z;\nclass %1\$sR\n{\n    const A = namespace\\B::class;\n}\n", ['Z\%sR']];
    }

    /** @param string[] $expected */
    #[DataProvider('loadedFiles')]
    public function testFindsClassesOfLoadedFiles(string $code, array $expected): void
    {
        $prefix = 'Known' . bin2hex(random_bytes(4));
        $file = $this->write("$prefix.php", '<?php' . sprintf($code, $prefix));
        $expected = array_map(static fn(string $name) => sprintf($name, $prefix), $expected);
        self::assertSame($expected, Parser::getClassesFromFile($file));
        Parser::load($file);
        self::assertSame($expected, Parser::getClassesFromFile($file));
    }

    public function testTellsWhichFileIsMissing(): void
    {
        $this->expectExceptionObject(new ConfigurationException("File MissingCest.php isn't readable, please check its permissions"));
        Parser::getClassesFromFile('MissingCest.php');
    }

    public function testTellsWhereCodeIsBroken(): void
    {
        $file = $this->write('BrokenCest.php', "<?php\n\nclass {");
        $this->expectException(TestParseException::class);
        $this->expectExceptionMessageMatches('~BrokenCest\.php.*3~s');
        Parser::load($file);
    }

    public function testRunsTheFile(): void
    {
        $name = 'Loaded' . bin2hex(random_bytes(4));
        Parser::load($this->write("$name.php", "<?php class $name {}"));
        self::assertTrue(class_exists($name, false));
    }
}

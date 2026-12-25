<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use Codeception\Configuration;
use Codeception\Lib\Console\Colorizer;
use Codeception\Lib\Console\DiffFactory;
use Codeception\Lib\Console\Message;
use Codeception\Lib\Console\Output;
use Codeception\Lib\Console\ReplHistory;
use PHPUnit\Framework\Attributes\TestWith;
use SebastianBergmann\Comparator\ComparisonFailure;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Tests\Support\UnitTestCase;

final class ConsoleTest extends UnitTestCase
{
    public function testBuildsMessages(): void
    {
        self::assertSame('Hello, you!', (string) new Message('Hello, %s%s')->with('you', '!'));
        self::assertSame('äb', new Message('äbc')->cut(2)->getMessage());
        self::assertSame('ä....', new Message('ä')->width(5, '.')->getMessage());
        self::assertSame('abcdef', new Message('abcdef')->width(3)->getMessage());
        self::assertSame('<info>a</info>', new Message('a')->style('info')->getMessage());
        self::assertSame('*a*', new Message('a')->center('*')->getMessage());
        self::assertSame('<a>', new Message('a')->center('<', '>')->getMessage());
        self::assertSame('1 2 3', new Message('2')->prepend('1 ')->append(new Message(' 3'))->getMessage());
    }

    #[TestWith(['<info>日本</info>', false, 4])]
    #[TestWith(['<info>a</info>', true, 14])]
    #[TestWith(['a<b, List<int>', false, 14])]
    public function testMeasuresWhatIsVisible(string $text, bool $includeTags, int $length): void
    {
        self::assertSame($length, new Message($text)->getLength($includeTags));
    }

    public function testWritesToTheOutput(): void
    {
        $output = $this->createMock(Output::class);
        $output->expects($this->once())->method('write')->with('a', false, Output::VERBOSITY_VERBOSE);
        $output->expects($this->once())->method('writeln')->with('a', Output::VERBOSITY_NORMAL);
        $message = new Message('a', $output);
        $message->write(Output::VERBOSITY_VERBOSE);
        $message->writeln();
        new Message('without an output')->writeln();
    }

    public function testShowsDifferences(): void
    {
        $failure = static fn($expected, $actual) => new ComparisonFailure($expected, $actual, $expected, $actual);
        self::assertSame("@@ @@\n a\n-b\n+c\n", new DiffFactory()->createDiff($failure("a\nb\n", "a\nc\n")));
        self::assertNull(new DiffFactory()->createDiff($failure('', '')));
        self::assertSame("@@ @@\n a\n<comment>-b</comment>\n<info>+c</info>\n", new Colorizer()->colorize("@@ @@\n a\n-b\n+c\n"));
    }

    public function testShowsDifferencesAsTheyAre(): void
    {
        $diff = " run \\\n-  --rm \\\n+  --it \\\n+<info>x</info>\n php";
        self::assertSame($diff, new OutputFormatter(false)->format(new Colorizer()->colorize($diff)));
        self::assertSame(" run \\\n\e[33m-  --rm \\\e[39m\n\e[32m+  --it \\\e[39m\n\e[32m+<info>x</info>\e[39m\n php", new OutputFormatter(true)->format(new Colorizer()->colorize($diff)));
    }

    public function testRemembersCommands(): void
    {
        $history = ReplHistory::getInstance();
        self::assertSame($history, ReplHistory::getInstance());
        $history->clear();
        $file = Configuration::outputDir() . 'stashed-commands';
        $history->save();
        self::assertFileDoesNotExist($file);
        $history->add('$I->see("a")');
        $history->add('$I->see("b")');
        self::assertCount(2, $history->getAll());
        try {
            $history->save();
            $history->add('$I->see("c")');
            $history->save();
            self::assertStringEqualsFile($file, "\$I->see(\"a\")\n\$I->see(\"b\")\n\$I->see(\"c\")\n");
        } finally {
            $history->clear();
            unlink($file);
        }
    }
}

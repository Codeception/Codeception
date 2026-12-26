<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use Codeception\Lib\Console\Message;
use Codeception\Lib\Console\Output;
use Codeception\Step\Action;
use Codeception\Step\Argument\PasswordArgument;
use Codeception\Util\Debug;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Output\StreamOutput;
use Tests\Support\UnitTestCase;

final class OutputTest extends UnitTestCase
{
    /** @var resource */
    private $stream;

    private function console(array $options = []): Output
    {
        $this->stream = fopen('php://memory', 'w+');
        $output = new Output($options);
        new \ReflectionProperty(StreamOutput::class, 'stream')->setValue($output, $this->stream);
        return $output;
    }

    private function written(): string
    {
        rewind($this->stream);
        return str_replace(PHP_EOL, "\n", stream_get_contents($this->stream));
    }

    public function testWritesLinesAsTheyAre(): void
    {
        $this->console(['colors' => false])->line('<info>a</info> \\', 'fail');
        self::assertSame("<info>a</info> \\\n", $this->written());
        $this->console(['colors' => true])->line('<b>', 'fail');
        self::assertSame("\e[31m<b>\e[39m\n", $this->written());
    }

    public function testDumpsValues(): void
    {
        $output = $this->console(['colors' => false]);
        $output->debug("two\nlines");
        $output->debug(['a' => null]);
        $output->notification('careful');
        $output->message('%s of %d', 'one', 2)->writeln();
        $output->message('100%')->writeln();
        self::assertSame("  two\n  lines\n  array:1 [\n    \"a\" => null\n  ]\ncareful\none of 2\n100%\n", $this->written());
    }

    public function testStylesOfAMessageHaveNoWidth(): void
    {
        $message = new Message('abc')->style('ok');
        self::assertSame([3, 12], [$message->getLength(), $message->getLength(true)]);
        self::assertSame('<ok>abc</ok>..', (string) $message->width(5, '.'));
    }

    #[TestWith([Output::VERBOSITY_VERBOSE, false])]
    #[TestWith([Output::VERBOSITY_VERY_VERBOSE, true])]
    public function testDebugsWhenItIsVerbose(int $verbosity, bool $expected): void
    {
        self::assertSame($expected, new Output(['verbosity' => $verbosity])->isDebugging());
    }

    public function testDebugMessagesNeedAnOutput(): void
    {
        $former = new \ReflectionProperty(Debug::class, 'output')->getValue();
        try {
            Debug::setOutput(null);
            Debug::debug('unheard');
            Debug::pause();
            self::assertSame([false, true], [Debug::isEnabled(), Debug::confirm('Sure?') === false]);
            Debug::setOutput($this->console(['colors' => false]));
            Debug::debug('heard');
            self::assertSame([true, "  heard\n"], [Debug::isEnabled(), $this->written()]);
        } finally {
            Debug::setOutput($former);
        }
    }

    public function testHidesPasswords(): void
    {
        $password = new PasswordArgument('secret');
        self::assertSame(['secret', '"******"'], [(string) $password, new Action('fill', [$password])->getArgumentsAsString()]);
    }
}

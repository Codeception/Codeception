<?php

declare(strict_types=1);

namespace Codeception\Internal\Report;

use Codeception\Configuration;
use Codeception\Event\StepEvent;
use Codeception\Event\TestEvent;
use Codeception\Events;
use Codeception\Internal\Options;
use Codeception\Internal\Outcome;
use Codeception\Internal\PhpUnit;
use Codeception\Internal\Status;
use Codeception\Lib\Console\Colorizer;
use Codeception\Lib\Console\DiffFactory;
use Codeception\Lib\Console\Output;
use Codeception\Lib\Notification;
use Codeception\ResultAggregator;
use Codeception\Step;
use Codeception\Step\Comment;
use Codeception\Step\ConditionalAssertion;
use Codeception\Step\Meta;
use Codeception\Suite;
use Codeception\Test\Descriptor;
use Codeception\Test\Interfaces\ScenarioDriven;
use Codeception\Test\TestCaseWrapper;
use Codeception\TestInterface;
use PHPUnit\Framework\ExpectationFailedException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Helper;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final class ConsoleReport implements EventSubscriberInterface
{
    private const int WIDTH = 72;

    private const int MAX_FRAMES = 10;

    private const array STYLES = ['success' => 'ok', 'failure' => 'fail', 'error' => 'fail'];

    public bool $isReplaced = false;

    private readonly bool $isInteractive;

    private readonly int|float $start;

    private ?Meta $metaStep = null;

    private string $started = '';

    /** @var array<string, string> */
    private array $formatted = [];

    /** @var list<string>|null */
    private ?array $focus = null;

    public function __construct(private readonly Output $output, private readonly Options $options = new Options())
    {
        $this->start = hrtime(true);
        $this->isInteractive = $options->interactive && $output->isDecorated() && !getenv('CI') && stream_isatty(STDOUT);
    }

    private function isDetailed(TestInterface $test): bool
    {
        return $test instanceof ScenarioDriven && ($this->options->steps || $this->output->isDebugging()) && !$this->isReplaced;
    }

    public static function getSubscribedEvents(): array
    {
        return [Events::TEST_START => 'printTestStart', Events::STEP_BEFORE => 'printStep'];
    }

    public function listenTo(EventDispatcherInterface $dispatcher): void
    {
        $printsSteps = $this->options->steps || $this->output->isDebugging();
        ($printsSteps || $this->isInteractive) && $dispatcher->addListener(Events::TEST_START, [$this, 'printTestStart']);
        $printsSteps && $dispatcher->addListener(Events::STEP_BEFORE, [$this, 'printStep']);
    }

    public function startSuite(Suite $suite): void
    {
        if ($this->isReplaced) {
            return;
        }
        $title = ucfirst($suite->getName()) . " Tests ({$suite->getTestCount()}) ";
        $this->output->writeln("\n<bold>" . OutputFormatter::escape($title) . '</bold>' . str_repeat('-', max(3, self::WIDTH - mb_strlen($title))));
        if ($this->output->isVerbose()) {
            $this->output->line('Modules: ' . implode(', ', array_keys($suite->getModules())));
        }
    }

    public function endSuite(): void
    {
        $this->isReplaced || $this->output->line(str_repeat('-', self::WIDTH));
    }

    public function printTestStart(TestEvent $event): void
    {
        $test = $event->getTest();
        if (!$this->isDetailed($test)) {
            if ($this->isInteractive && !$this->isReplaced && !$this->options->silent) {
                $this->started = Descriptor::getTestAsString($test);
                // without wrapping, as only one line is replaced
                $this->output->write("\e[?7l- " . $this->formattedTitle($this->started) . " (-.--s) \e[?7h", false, Output::OUTPUT_RAW);
            }
            return;
        }
        $this->metaStep = null;
        $this->output->writeln($this->formattedTitle(Descriptor::getTestAsString($test)), Output::OUTPUT_RAW);
        $this->output->line('Signature: ' . Descriptor::getTestSignature($test) . "\nTest: " . Descriptor::getTestFullName($test) . "\nScenario --");
    }

    private static function title(string $title): string
    {
        $title = OutputFormatter::escape($title);
        return preg_replace('~^([^:]+:)(?= )~', '<focus>$1</focus>', $title) ?? $title;
    }

    private function formattedTitle(string $title): string
    {
        if (strpbrk($title, "<>\\\0") !== false) {
            return (string) $this->output->getFormatter()->format(self::title($title));
        }
        $length = strcspn($title, ':');
        if ($length === 0 || ($title[$length + 1] ?? '') !== ' ') {
            return $title;
        }
        [$start, $end] = $this->focus ??= explode('|', (string) $this->output->getFormatter()->format('<focus>|</focus>'));
        return $start . substr($title, 0, $length + 1) . $end . substr($title, $length + 1);
    }

    private static function sentenceOf(Step $step): string
    {
        return $step instanceof Meta && $step->isSentence
            ? $step->getPrefix() . mb_lcfirst($step->getAction())
            : $step->getSentence();
    }

    public function printStep(StepEvent $event): void
    {
        $step = $event->getStep();
        $mayBeEmpty = !in_array($step::class, [Step\Action::class, Step\Assertion::class, Step\Condition::class], true);
        if (!$this->isDetailed($event->getTest()) || ($mayBeEmpty && (string) $step === '')) {
            return;
        }
        $meta = $step->getMetaStep();
        if ($meta && $meta !== $this->metaStep) {
            $this->output->line(' ' . self::sentenceOf($meta));
        }
        $this->metaStep = $step instanceof Meta ? $step : $meta;
        $this->output->line(($meta ? '   ' : ' ') . self::sentenceOf($step));
    }

    public function printOutcome(Outcome $outcome): void
    {
        if ($this->options->silent || $this->isReplaced) {
            return;
        }
        $style = self::STYLES[$outcome->status->value] ?? 'pending';
        if ($this->isDetailed($outcome->test)) {
            $name = match ($outcome->status) {
                Status::Success => 'PASSED',
                Status::Failure => 'FAIL',
                default => strtoupper($outcome->status->name),
            };
            $this->output->line(" $name", $style);
            $fail = $outcome->getFail();
            $fail && !$outcome->status->isDefect() && $this->output->line($fail->getMessage());
            $this->output->writeln('');
            return;
        }
        $soft = $outcome->softFailures();
        $mark = $soft ? ' ' . ($soft > 1 ? "{$soft}x" : '') . '[F]' : '';
        $title = Descriptor::getTestAsString($outcome->test);
        $end = $mark . sprintf(' (%.2fs)', $outcome->time);
        $beginning = '';
        if ($this->isInteractive) {
            // inserts or deletes characters in front of what the test has printed
            $missing = strlen($end) - strlen(' (0.00s)');
            if ($title !== $this->started) {
                $missing += Helper::width($title) - Helper::width($this->started);
            }
            $beginning = "\r" . ($missing === 0 ? '' : "\e[" . abs($missing) . ($missing > 0 ? '@' : 'P'));
        }
        $ascii = $this->output->ascii;
        $symbol = $this->formatted["$style $ascii {$outcome->status->value}"] ??= (string) $this->output->getFormatter()->format("<$style>{$outcome->status->symbol($ascii)}</$style> ");
        $this->output->writeln($beginning . $symbol . $this->formattedTitle($title) . $end, Output::OUTPUT_RAW);
    }

    public function finish(ResultAggregator $result): void
    {
        if ($this->isReplaced) {
            $this->printNotifications();
            return;
        }
        $this->output->line(sprintf("\nTime: %s, Memory: %.2f MB\n", self::duration((hrtime(true) - $this->start) / 1e9), memory_get_peak_usage(true) / 1048576));
        $isVerbose = $this->output->isVerbose();
        foreach ([Status::Error, Status::Failure, Status::Useless, ...$isVerbose ? [Status::Incomplete, Status::Skipped] : []] as $status) {
            $this->printOutcomes($result, $status);
        }
        $this->printNotifications();
        $this->printSummary($result);
        if (!$isVerbose && $result->count(Status::Incomplete) + $result->count(Status::Skipped)) {
            $this->output->line('run with `-v` to get more info about skipped or incomplete tests');
        }
    }

    private function printNotifications(): void
    {
        foreach ($this->options->silent || !class_exists(Notification::class, false) ? [] : Notification::all() as $message) {
            $this->output->line($message, 'pending');
        }
    }

    private function printOutcomes(ResultAggregator $result, Status $status): void
    {
        $fails = $result->fails($status);
        $count = count($fails);
        $count && $this->output->line($count === 1 ? "There was 1 {$status->noun(1)}:" : "There were $count {$status->noun($count)}:");
        foreach ($fails as $i => $event) {
            $this->printFail($i + 1, $event->getTest(), $event->getFail());
        }
    }

    private function printFail(int $number, TestInterface $test, \Throwable $fail): void
    {
        $status = Status::of($fail);
        $scenario = $test instanceof ScenarioDriven || $test instanceof TestCaseWrapper ? $test->getScenario() : null;
        $steps = array_values($scenario?->getSteps() ?? []);
        $failed = array_find_key(array_reverse($steps, true), static fn(Step $step) => $step->failure === $fail);
        $this->output->writeln("$number) " . $this->formattedTitle(Descriptor::getTestAsString($test)), Output::OUTPUT_RAW);
        $this->output->line(' Test  ' . self::link($test->getMetadata()->getFilename(), self::lineOf($fail, $test), Descriptor::getTestFullName($test)));
        if ($failed !== null) {
            $step = $steps[$failed]->getMetaStep()?->isSentence ? $steps[$failed]->getMetaStep() : $steps[$failed];
            $this->output->line(' Step  ' . mb_ucfirst(trim((string) $step)));
        }

        $message = PhpUnit::withInstallHint(trim($fail->getMessage()));
        $message = $message === '' ? '(no message)' : $message;
        $isFailure = $status === Status::Failure;
        $this->output->writeln(match (true) {
            $isFailure => '<fail> Fail  ' . OutputFormatter::escape($message) . '</fail>',
            $status->isDefect() => '<fail> [' . $fail::class . '] ' . OutputFormatter::escape($message) . '</fail>',
            default => '<pending>' . OutputFormatter::escape($message) . '</pending>',
        });
        $comparison = $fail instanceof ExpectationFailedException ? $fail->getComparisonFailure() : null;
        if ($comparison && $diff = new DiffFactory()->createDiff($comparison)) {
            $this->output->line('- Expected | + Actual');
            $this->output->writeln(new Colorizer()->colorize(rtrim($diff)));
        }
        if ($status->isDefect() || $status === Status::Useless) {
            $this->printSteps($steps, $failed);
        }
        if ($status->isDefect()) {
            $this->printTrace($fail);
            $this->options->noArtifacts || $this->printArtifacts($test);
        }
        $this->output->writeln('');
    }

    /** @param Step[] $steps */
    private function printSteps(array $steps, ?int $failed): void
    {
        if ($failed !== null && $steps[$failed] instanceof ConditionalAssertion) {
            $steps = array_slice($steps, 0, $failed + 1, true);
        }
        if (!$steps) {
            return;
        }
        $this->output->line("\nScenario Steps:\n");
        foreach (array_slice(array_reverse($steps, true), 0, $this->output->isVerbose() ? null : 6, true) as $i => $step) {
            $file = $step instanceof Comment ? null : $step->getFilePath();
            $line = (int) $step->getLineNumber();
            $location = $file === null ? null : self::link(codecept_absolute_path($file), $line, "$file:$line");
            $style = match (true) {
                $step->hasFailed() => 'fail',
                $step instanceof Comment => 'dim',
                default => null,
            };
            $this->output->line(' ' . ($i + 1) . ". {$step->getPhpCode(Step::DEFAULT_MAX_LENGTH)}" . ($location === null ? '' : " at $location"), $style);
        }
        $this->output->writeln('');
    }

    private function printTrace(\Throwable $fail): void
    {
        $isComplete = $this->output->getVerbosity() >= Output::VERBOSITY_DEBUG;
        for ($e = $fail; $e; $e = $e->getPrevious()) {
            $e === $fail || $this->output->line('Caused by: [' . $e::class . "] {$e->getMessage()}");
            foreach (array_slice(self::framesOf($e, $isComplete), 0, $isComplete ? null : self::MAX_FRAMES) as $i => ['file' => $file, 'line' => $line]) {
                $path = codecept_relative_path($file);
                $this->output->line('#' . ($i + 1) . '  ' . self::link($file, $line, (str_starts_with($path, '..') ? $file : $path) . ":$line"));
            }
        }
    }

    private static function lineOf(\Throwable $fail, TestInterface $test): int
    {
        $frames = [['file' => $fail->getFile(), 'line' => $fail->getLine()], ...$fail->getTrace()];
        return array_find($frames, static fn(array $frame) => ($frame['file'] ?? null) === $test->getMetadata()->getFilename())['line'] ?? 1;
    }

    private static function link(string $file, int $line, string $default): string
    {
        $url = Configuration::config()['settings']['editor_url'] ?? null;
        return is_string($url) ? strtr($url, ['%%file%%' => $file, '%%line%%' => $line]) : $default;
    }

    private function printArtifacts(TestInterface $test): void
    {
        $reports = $test->getMetadata()->getReports();
        $reports && $this->output->line("\nArtifacts:\n");
        foreach ($reports as $type => $report) {
            $this->output->line(ucfirst((string) $type) . ': ' . self::textOf($report));
        }
    }

    public static function textOf(mixed $report): string
    {
        return is_string($report) || $report instanceof \Stringable
            ? (string) $report
            : (string) json_encode($report, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @return list<array{file: string, line: int}> */
    private static function framesOf(\Throwable $fail, bool $isComplete = false): array
    {
        $frames = array_values(array_filter($fail->getTrace(), static fn(array $frame) => isset($frame['file'], $frame['line'])));
        $origin = ['file' => $fail->getFile(), 'line' => $fail->getLine()];
        if (!$frames || array_diff_assoc($origin, array_intersect_key($frames[0], $origin))) {
            array_unshift($frames, $origin);
        }
        if ($isComplete) {
            return $frames;
        }
        return array_values(array_filter($frames, static fn(array $frame) => !self::isInternal($frame['file']))) ?: [$frames[0]];
    }

    private static function isInternal(string $file): bool
    {
        $root = dirname(__DIR__, 4) . DIRECTORY_SEPARATOR;
        return array_any([$root . 'src', $root . 'app.php'], static fn(string $path) => str_starts_with($file, $path))
            || preg_match('~[/\\\\](?:codecept(?:\.phar)?$|vendor[/\\\\](?:phpunit|codeception|symfony[/\\\\](?:console|event-dispatcher))[/\\\\]|_generated[/\\\\])~', $file);
    }

    public static function describe(\Throwable $fail): string
    {
        if (!Status::of($fail)->isDefect()) {
            return $fail->getMessage();
        }
        $comparison = $fail instanceof ExpectationFailedException ? $fail->getComparisonFailure() : null;
        $diff = $comparison ? trim(DiffFactory::diffOf($comparison)) : '';
        $trace = array_map(static fn(array $frame) => "$frame[file]:$frame[line]", self::framesOf($fail));
        return (Status::of($fail) === Status::Failure ? '' : $fail::class . ': ') . PhpUnit::withInstallHint($fail->getMessage()) . ($diff === '' ? '' : "\n$diff") . "\n\n" . implode("\n", $trace);
    }

    private function printSummary(ResultAggregator $result): void
    {
        if ($result->count() === 0) {
            $this->output->line('No tests executed!', 'warning');
            return;
        }
        $counts = [sprintf('Tests: %d, Assertions: %d', $result->count(), $result->assertions)];
        foreach ([Status::Error, Status::Failure, Status::Skipped, Status::Incomplete, Status::Useless] as $status) {
            if ($result->count($status)) {
                $counts[] = "{$status->plural()}: {$result->count($status)}";
            }
        }
        $counts = implode(', ', $counts) . '.';
        [$text, $style] = match (true) {
            $result->count(Status::Error) > 0 => ["ERRORS!\n$counts", 'error'],
            !$result->wasSuccessful() => ["FAILURES!\n$counts", 'error'],
            $result->count() !== $result->count(Status::Success) => ["OK, but incomplete, skipped, or useless tests!\n$counts", 'warning'],
            default => [sprintf('OK (%d test%s, %d assertion%s)', $result->count(), $result->count() === 1 ? '' : 's', $result->assertions, $result->assertions === 1 ? '' : 's'), 'success'],
        };
        $this->output->line($text, $style);
    }

    private static function duration(float $seconds): string
    {
        $ms = (int) round($seconds * 1000);
        $hours = $ms < 3_600_000 ? '' : sprintf('%02d:', intdiv($ms, 3_600_000));
        return $hours . sprintf('%02d:%02d.%03d', intdiv($ms, 60_000) % 60, intdiv($ms, 1000) % 60, $ms % 1000);
    }
}

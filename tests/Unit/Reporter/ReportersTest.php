<?php

declare(strict_types=1);

namespace Tests\Unit\Reporter;

use Codeception\Event\FailEvent;
use Codeception\Event\PrintResultEvent;
use Codeception\Event\SuiteEvent;
use Codeception\Event\TestEvent;
use Codeception\Internal\Outcome;
use Codeception\Internal\Report\ConsoleReport;
use Codeception\Internal\Status;
use Codeception\Lib\Console\Output;
use Codeception\Reporter\HtmlReporter;
use Codeception\Reporter\ReportPrinter;
use Codeception\ResultAggregator;
use Codeception\Step\Action;
use Codeception\Step\Meta;
use Codeception\Suite;
use Codeception\Test\Cept;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Tests\Support\UnitTestCase;

final class ReportersTest extends UnitTestCase
{
    private string $printed = '';

    private function console(): Output
    {
        $output = $this->createStub(Output::class);
        $output->method('line')->willReturnCallback(function (string $text = '', ?string $style = null): void {
            $this->printed .= "[$style] $text\n";
        });
        $output->method('writeln')->willReturnCallback(function (string|iterable $text): void {
            $this->printed .= "$text\n";
        });
        return $output;
    }

    private static function cept(string $feature = 'buy <books>'): Cept
    {
        $test = new Cept('Shop', __FILE__);
        $test->getMetadata()->setFeature($feature);
        return $test;
    }

    private static function observe(HtmlReporter|ReportPrinter $reporter): ResultAggregator
    {
        $result = new ResultAggregator();
        $methods = ['testSuccess' => 'success', 'testFailure' => 'failure', 'testError' => 'error', 'testSkipped' => 'skipped', 'testIncomplete' => 'incomplete', 'testUseless' => 'useless'];
        foreach ($methods as $method => $status) {
            $fail = new \RuntimeException("<$status>");
            $reporter->$method($status === 'success' ? new TestEvent(self::cept($status), 0.5) : new FailEvent(self::cept($status), $fail));
            $result->add(new Outcome(self::cept($status), Status::from($status), 0.5, 1, 'Web', $status === 'success' ? [] : [$fail]));
        }
        return $result;
    }

    #[TestWith([HtmlReporter::class])]
    #[TestWith([ReportPrinter::class])]
    public function testListensWithMethodsThatExist(string $class): void
    {
        foreach ($class::getSubscribedEvents() as $method) {
            self::assertTrue(method_exists($class, $method), $method);
        }
    }

    public function testPrintsALinePerTest(): void
    {
        $printer = new ReportPrinter([], $this->console());
        $result = self::observe($printer);
        $printer->afterResult(new PrintResultEvent($result));
        foreach (['Success' => ['ok', 'Ok'], 'Failure' => ['fail', 'FAIL'], 'Error' => ['fail', 'ERROR'], 'Skipped' => ['pending', 'Skipped'], 'Incomplete' => ['pending', 'Incomplete'], 'Useless' => ['pending', 'Useless']] as $name => [$style, $text]) {
            self::assertStringContainsString("[$style] " . str_pad("ShopCept: $name", 75, '.') . "$text\n", $this->printed);
        }
        self::assertStringContainsString('Successful: 1. Failed: 2. Incomplete: 1. Skipped: 1. Useless: 1.', $this->printed);
    }

    public function testPrintsNamesWithPercentSigns(): void
    {
        new ReportPrinter([], $this->console())->testSuccess(new TestEvent(self::cept('100% %s %d %%'), 0));
        self::assertStringContainsString('ShopCept: 100% %s %d %%', $this->printed);
    }

    public function testShortensLongNames(): void
    {
        new ReportPrinter([], $this->console())->testSuccess(new TestEvent(self::cept(str_repeat('x', 100)), 0));
        self::assertStringContainsString('ShopCept: X' . str_repeat('x', 59) . ".....Ok\n", $this->printed);
    }

    public function testPrintsWhenThereIsNothing(): void
    {
        new ReportPrinter([], $this->console())->afterResult(new PrintResultEvent(new ResultAggregator()));
        self::assertStringContainsString('Successful: 0.', $this->printed);
    }

    private function page(HtmlReporter $reporter, ResultAggregator $result): \Dom\HTMLDocument
    {
        $reporter->afterResult(new PrintResultEvent($result));
        return \Dom\HTMLDocument::createFromFile("{$this->directory()}/report.html", LIBXML_NOERROR);
    }

    public function testWritesAPage(): void
    {
        $reporter = new HtmlReporter(['html' => "{$this->directory()}/report.html"], $this->console());
        $suite = new Suite(new EventDispatcher());
        $suite->setName('web');
        $reporter->beforeSuite(new SuiteEvent($suite));
        $page = $this->page($reporter, self::observe($reporter));
        self::assertSame('Web Tests', $page->querySelector('h3')->textContent);
        self::assertStringContainsString('FAILED (', $page->querySelector('h1')->textContent);
        foreach (['Success', 'Failed', 'Error', 'Skipped', 'Incomplete', 'Useless'] as $kind) {
            self::assertCount(2, $page->querySelectorAll("tr.scenario$kind"), $kind);
            self::assertSame('1', $page->querySelector("td.scenario{$kind}Value")->textContent);
            self::assertSame(2, $page->querySelector("td.scenario{$kind}Value")->parentElement->childElementCount);
            self::assertStringEndsWith(' 1', $page->querySelector("#toolbar-filter a[data-kind=scenario$kind]")->textContent);
            self::assertSame(in_array($kind, ['Failed', 'Error'], true), !$page->querySelector("tr.scenario$kind div[id]")->hasAttribute('hidden'), $kind);
        }
        // robo-paracept renumbers these elements when it merges reports
        self::assertSame(['1', '2', '3', '4', '5', '6'], array_map(static fn(\Dom\Element $div) => substr($div->id, strlen('stepContainer')), iterator_to_array($page->querySelectorAll('.scenarioRow div[id^=stepContainer]'))));
        self::assertStringContainsString('<failure>', $page->querySelector('.scenarioFailed pre')->textContent);
        self::assertStringContainsString('report.html', $this->printed);
    }

    public function testShowsStepsAndArtifacts(): void
    {
        $test = self::cept();
        $scenario = $test->getScenario();
        $scenario->addStep(new Action('amOnPage', ['/<a>']));
        $page = new Meta('signIn', ['davert'], 'LoginPage');
        foreach (['fillField', 'click'] as $action) {
            $step = new Action($action);
            $step->setMetaStep($page);
            $scenario->addStep($step);
        }
        $step->setFailed(true);
        $test->getMetadata()->addSoftFailure(new \Exception('soft'));
        $test->getMetadata()->addReport('html', "{$this->directory()}/deep/fail.html");
        $test->getMetadata()->addReport('png', "{$this->directory()}/fail.png");
        $test->getMetadata()->addReport('log', "{$this->directory()}/fail.log");
        $reporter = new HtmlReporter(['html' => "{$this->directory()}/report.html"], $this->console());
        $reporter->testFailure(new FailEvent($test, new \Exception('first')));
        $reporter->testError(new FailEvent($test, new \Exception('second')));
        $page = $this->page($reporter, new ResultAggregator());
        self::assertCount(2, $page->querySelectorAll('tr.scenarioRow'));
        self::assertSame(['Exception: soft', 'Exception: first', 'Exception: second'], array_map(static fn(\Dom\Element $pre) => strtok($pre->textContent, "\n"), iterator_to_array($page->querySelectorAll('pre'))));
        self::assertSame(['I am on page "/<a>"', 'LoginPage: sign in "davert"', 'I fill field', 'I click'], array_map(static fn(\Dom\Element $step) => trim($step->textContent), iterator_to_array($page->querySelectorAll('.stepName'))));
        self::assertCount(2, $page->querySelectorAll('.substeps .stepName'));
        self::assertSame('I click', trim($page->querySelector('.failedStep')->textContent));
        self::assertSame(['deep/fail.html', 'fail.log'], array_map(static fn(\Dom\Element $link) => $link->getAttribute('href'), iterator_to_array($page->querySelectorAll('div[id] a'))));
        self::assertSame('fail.png', $page->querySelector('img')->getAttribute('src'));
        self::assertStringContainsString('ShopCept » Buy <books>', $page->querySelector('p.scenarioError')->textContent);
    }

    public static function reports(): iterable
    {
        yield 'text' => ['{"error":"no <user>"}', '{"error":"no <user>"}'];
        yield 'text of several lines' => ["/a\n%d <b>", "/a\n%d <b>"];
        yield 'address in a text' => ["http://localhost\nis down", "http://localhost\nis down"];
        yield 'long text' => ['/9j/' . str_repeat('A', 10_000), '/9j/' . str_repeat('A', 10_000)];
        yield 'binary' => ["\xFF\0<", "\u{FFFD}<"];
        yield 'nothing' => ['', ''];
        yield 'array' => [['a' => ["é/\xFF", NAN]], "{\"a\":[\"é/\u{FFFD}\",0]}"];
        yield 'null' => [null, 'null'];
        yield 'object' => [new \ArrayObject(['a' => 1]), '{"a":1}'];
        yield 'missing file' => ['missing.log', 'missing.log'];
    }

    #[DataProvider('reports')]
    public function testShowsReportsThatAreNoFiles(mixed $report, string $expected): void
    {
        $test = self::cept();
        $test->getMetadata()->addReport('<body>', $report);
        $reporter = new HtmlReporter(['html' => "{$this->directory()}/report.html"], $this->console());
        $reporter->testSuccess(new TestEvent($test, 0));
        $page = $this->page($reporter, new ResultAggregator());
        self::assertCount(0, $page->querySelectorAll('div[id] a'));
        self::assertSame("<body>:$expected", trim($page->querySelector('div[id]')->textContent));
    }

    public function testLinksToFiles(): void
    {
        $this->write('a#1/50%25.log');
        $test = self::cept();
        $relative = codecept_relative_path($this->directory());
        foreach (["{$this->directory()}/a#1/50%25.log", 'a#1/50%25.log', "$relative/a#1/50%25.log", "{$this->directory()}/what?.log", 'https://localhost/%20?a=1&b#c', new \SplFileInfo("{$this->directory()}/fail.log")] as $i => $report) {
            $test->getMetadata()->addReport("log$i", $report);
        }
        $reporter = new HtmlReporter(['html' => "{$this->directory()}/report.html"], $this->console());
        $reporter->testSuccess(new TestEvent($test, 0));
        $links = $this->page($reporter, new ResultAggregator())->querySelectorAll('div[id] a');
        self::assertSame([...array_fill(0, 3, 'a%231/50%2525.log'), 'what%3F.log', 'https://localhost/%20?a=1&b#c', 'fail.log'], array_map(static fn(\Dom\Element $link) => $link->getAttribute('href'), iterator_to_array($links)));
    }

    #[TestWith([0, '00:00.000'])]
    #[TestWith([59.9996, '01:00.000'])]
    #[TestWith([754.32, '12:34.320'])]
    #[TestWith([3599.9999, '01:00:00.000'])]
    #[TestWith([4512.3, '01:15:12.300'])]
    #[TestWith([360_000, '100:00:00.000'])]
    public function testPrintsDurations(float $seconds, string $expected): void
    {
        self::assertSame($expected, new \ReflectionMethod(ConsoleReport::class, 'duration')->invoke(null, $seconds));
    }

    public function testTellsWhenThePageCannotBeWritten(): void
    {
        $this->expectExceptionMessage("Can't write the report");
        new HtmlReporter(['html' => "{$this->directory()}/missing/report.html"], $this->console())->afterResult(new PrintResultEvent(new ResultAggregator()));
    }
}

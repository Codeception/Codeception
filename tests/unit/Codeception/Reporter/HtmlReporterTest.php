<?php

declare(strict_types=1);

namespace Codeception\Reporter;

use Codeception\Event\FailEvent;
use Codeception\Event\PrintResultEvent;
use Codeception\Lib\Console\Output;
use Codeception\ResultAggregator;
use Codeception\Test\Metadata;
use Codeception\Test\Test;
use Codeception\Test\Unit;
use DOMDocument;
use DOMXPath;
use Exception;
use PHPUnit\Framework\AssertionFailedError;

final class HtmlReporterTest extends Unit
{
    private string $reportFile;

    protected function _setUp(): void
    {
        $this->reportFile = tempnam(sys_get_temp_dir(), 'codecept-html-report');
    }

    protected function _tearDown(): void
    {
        @unlink($this->reportFile);
    }

    public function testErrorsAndFailuresAreReportedSeparately(): void
    {
        $reporter = new HtmlReporter(['html' => $this->reportFile], $this->createMock(Output::class));
        $result = new ResultAggregator();

        $error = new FailEvent($this->createTest('ErroredTest'), new Exception('Something broke'), 0.1);
        $reporter->testError($error);
        $result->addError($error);

        foreach (['FailedTest1', 'FailedTest2'] as $name) {
            $failure = new FailEvent($this->createTest($name), new AssertionFailedError('Assertion failed'), 0.1);
            $reporter->testFailure($failure);
            $result->addFailure($failure);
        }

        $reporter->afterResult(new PrintResultEvent($result));

        $xpath = $this->loadReport();

        $this->assertSame('1', $this->toolbarCount($xpath, 'Errors'));
        $this->assertSame('2', $this->toolbarCount($xpath, 'Failed'));
        $this->assertSame('1', trim($xpath->evaluate('string(//td[@class="scenarioErrorValue"])')));
        $this->assertSame('2', trim($xpath->evaluate('string(//td[@class="scenarioFailedValue"])')));

        $this->assertStringContainsString('ErroredTest', $xpath->evaluate('string(//p[contains(@class, "scenarioError")])'));
        $this->assertSame(2, $xpath->query('//p[contains(@class, "scenarioFailed")]')->length);
        $this->assertSame(0, $xpath->query('//p[contains(@class, "scenarioFailed")][contains(., "ErroredTest")]')->length);
    }

    public function testSummaryTableRowsAreWellFormed(): void
    {
        $reporter = new HtmlReporter(['html' => $this->reportFile], $this->createMock(Output::class));
        $reporter->afterResult(new PrintResultEvent(new ResultAggregator()));

        $xpath = $this->loadReport();

        foreach ($xpath->query('//div[@id="stepContainerSummary"]//tr') as $row) {
            $this->assertSame(2, $xpath->query('td', $row)->length, 'Each summary row has a label and a value');
        }
        $this->assertSame(6, $xpath->query('//div[@id="stepContainerSummary"]//tr')->length);
    }

    private function createTest(string $name): Test
    {
        $test = $this->createMock(Test::class);
        $test->method('toString')->willReturn($name);
        $test->method('getMetadata')->willReturn(new Metadata());
        return $test;
    }

    private function toolbarCount(DOMXPath $xpath, string $title): string
    {
        $link = $xpath->evaluate(sprintf('string(//ul[@id="toolbar-filter"]//a[@title="%s"])', $title));
        return preg_replace('/\D/', '', $link);
    }

    private function loadReport(): DOMXPath
    {
        $document = new DOMDocument();
        $this->assertTrue(@$document->loadHTMLFile($this->reportFile));
        return new DOMXPath($document);
    }
}

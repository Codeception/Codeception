<?php

declare(strict_types=1);

namespace Codeception\Internal\Report;

use Codeception\Exception\ConfigurationException;
use Codeception\Internal\Outcome;
use Codeception\Internal\Status;
use Codeception\Lib\Console\Output;
use Codeception\Test\Descriptor;
use Codeception\Test\Gherkin;
use Codeception\Test\Interfaces\Reported;
use Codeception\Test\TestCaseWrapper;

final class JUnitReport
{
    /** @var array<string, array<string, list<array<string, mixed>>>> test cases by suite, then by file and class; only texts, so that tests can be freed */
    private array $suites = [];

    public function __construct(private readonly Output $output, private readonly bool $strict = false, private readonly bool $byClass = false)
    {
    }

    public function add(Outcome $outcome): void
    {
        $test = $outcome->test;
        $fields = $test instanceof Reported ? $test->getReportFields() : ['name' => $test->toString()];
        $file = $test->getMetadata()->getFilename();
        $class = $this->byClass ? $fields['class'] ?? ($test instanceof Gherkin ? $test->getFeature() : $test->getMetadata()->getName()) : '';
        $this->suites[$outcome->suite][$this->byClass ? "$file:$class" : ''][] = [
            'class' => $class,
            'attributes' => ($this->strict ? array_diff_key($fields, ['feature' => 1]) : $fields)
                + ['assertions' => $outcome->assertions, 'time' => sprintf('%.6F', $outcome->time)],
            'file' => $file,
            'status' => $outcome->status,
            'assertions' => $outcome->assertions,
            'time' => $outcome->time,
            'fails' => array_map(static fn(\Throwable $fail) => self::describe($outcome, $fail), $outcome->fails),
            'output' => $test instanceof TestCaseWrapper ? $test->getOutput() : '',
        ];
    }

    /** @return array{string, string, string} element, type and text */
    private static function describe(Outcome $outcome, \Throwable $fail): array
    {
        $status = $outcome->statusOf($fail);
        if ($status === Status::Useless) {
            return ['error', '', 'Useless Test'];
        }
        $title = str_replace(':', '::', Descriptor::getTestSignature($outcome->test));
        // titles of scenarios contain their example
        $title .= $outcome->test instanceof Gherkin ? '' : Descriptor::exampleSuffix($outcome->test->getMetadata());
        $text = "$title\n" . ConsoleReport::describe($fail);
        return [$status->isDefect() ? $status->value : 'skipped', $fail::class, $text];
    }

    public function write(string $file): void
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $root = new \DOMElement('testsuites');
        $document->appendChild($root);
        foreach ($this->suites as $name => $classes) {
            $suite = $this->addSuite($root, ['name' => $name], array_merge(...array_values($classes)));
            foreach ($classes as $cases) {
                $parent = $this->byClass ? $this->addSuite($suite, ['name' => $cases[0]['class'], 'file' => $cases[0]['file']], $cases) : $suite;
                foreach ($cases as $case) {
                    self::addCase($parent, $case);
                }
            }
        }
        @file_put_contents($file, $document->saveXML()) === false && throw new ConfigurationException("Can't write the report to $file");
        $this->output->line('- ' . ($this->byClass ? 'PHPUNIT' : 'JUNIT') . " XML report generated in file://$file");
    }

    private function addSuite(\DOMElement $parent, array $attributes, array $cases): \DOMElement
    {
        $suite = new \DOMElement('testsuite');
        $parent->appendChild($suite);
        $counts = array_count_values(array_map(static fn(array $case) => $case['status']->value, $cases));
        $count = static fn(Status $status) => $counts[$status->value] ?? 0;
        self::setAttributes($suite, $attributes + [
            'tests' => count($cases),
            'assertions' => array_sum(array_column($cases, 'assertions')),
            'errors' => $count(Status::Error),
            'failures' => $count(Status::Failure),
            'skipped' => $count(Status::Skipped) + $count(Status::Incomplete),
            'useless' => $this->strict ? null : $count(Status::Useless),
            'time' => sprintf('%.6F', array_sum(array_column($cases, 'time'))),
        ]);
        return $suite;
    }

    private static function addCase(\DOMElement $suite, array $case): void
    {
        $element = new \DOMElement('testcase');
        $suite->appendChild($element);
        self::setAttributes($element, $case['attributes']);
        foreach ($case['fails'] as [$name, $type, $text]) {
            $fail = self::addText($element, $name, $text);
            $type === '' || $fail->setAttribute('type', $type);
        }
        $case['output'] === '' || self::addText($element, 'system-out', $case['output']);
    }

    private static function addText(\DOMElement $parent, string $name, string $text): \DOMElement
    {
        $element = new \DOMElement($name);
        $parent->appendChild($element);
        $element->textContent = self::printable($text);
        return $element;
    }

    private static function printable(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        return preg_replace('~[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]~u', '?', $text) ?? $text;
    }

    private static function setAttributes(\DOMElement $element, array $attributes): void
    {
        foreach ($attributes as $name => $value) {
            $value === null || $element->setAttribute((string) $name, self::printable((string) $value));
        }
    }
}

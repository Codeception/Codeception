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
        $fields += isset($fields['class']) ? ['classname' => strtr($fields['class'], '\\', '.')] : [];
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
        $xml = \XMLWriter::toMemory();
        $xml->setIndent(true);
        $xml->setIndentString('  ');
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('testsuites');
        foreach ($this->suites as $name => $classes) {
            $this->startSuite($xml, ['name' => $name], array_merge(...array_values($classes)));
            foreach ($classes as $cases) {
                $this->byClass && $this->startSuite($xml, ['name' => $cases[0]['class'], 'file' => $cases[0]['file']], $cases);
                foreach ($cases as $case) {
                    self::writeCase($xml, $case);
                }
                $this->byClass && $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endDocument();
        @file_put_contents($file, $xml->flush()) === false && throw new ConfigurationException("Can't write the report to $file");
        $this->output->line('- ' . ($this->byClass ? 'PHPUNIT' : 'JUNIT') . " XML report generated in file://$file");
    }

    private function startSuite(\XMLWriter $xml, array $attributes, array $cases): void
    {
        $counts = array_count_values(array_map(static fn(array $case) => $case['status']->value, $cases));
        $count = static fn(Status $status) => $counts[$status->value] ?? 0;
        $xml->startElement('testsuite');
        self::writeAttributes($xml, $attributes + [
            'tests' => count($cases),
            'assertions' => array_sum(array_column($cases, 'assertions')),
            'errors' => $count(Status::Error),
            'failures' => $count(Status::Failure),
            'skipped' => $count(Status::Skipped) + $count(Status::Incomplete),
            'useless' => $this->strict ? null : $count(Status::Useless),
            'time' => sprintf('%.6F', array_sum(array_column($cases, 'time'))),
        ]);
    }

    private static function writeCase(\XMLWriter $xml, array $case): void
    {
        $xml->startElement('testcase');
        self::writeAttributes($xml, $case['attributes']);
        foreach ($case['fails'] as [$name, $type, $text]) {
            $xml->startElement($name);
            $type === '' || $xml->writeAttribute('type', $type);
            $xml->text(self::printable($text));
            $xml->endElement();
        }
        $case['output'] === '' || $xml->writeElement('system-out', self::printable($case['output']));
        $xml->endElement();
    }

    private static function printable(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        return preg_replace('~[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]~u', '?', $text) ?? $text;
    }

    private static function writeAttributes(\XMLWriter $xml, array $attributes): void
    {
        foreach (array_filter($attributes, static fn(mixed $value) => $value !== null) as $name => $value) {
            $xml->writeAttribute((string) $name, self::printable((string) $value));
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Cli;

use Codeception\Attribute\Examples;
use Codeception\Example;
use Tests\Support\CliTester;

final class ReportsCest
{
    public function _before(CliTester $I): void
    {
        $I->amInAnEmptyProject();
        $I->writeProjectFile('codeception.yml', "paths: {output: out}\nbootstrap: helper.php\nsettings: {report_useless_tests: true}\nsuites: {Unit: {path: Unit, actor: UnitTester, modules: {enabled: [\\Seer]}}}");
        $I->writeProjectFile('tests/helper.php', '<?php class Seer extends Codeception\Module { public function seeValue($expected, $actual) { $this->assertSame($expected, $actual); }
            public function _failed(Codeception\TestInterface $test, Exception $e) { @mkdir(codecept_output_dir("pages")); file_put_contents($file = codecept_output_dir("pages/fail.html"), "x"); $test->getMetadata()->addReport("html", $file); } }');
        $I->writeProjectFile('tests/Unit/KindsCest.php', <<<'PHP'
            <?php
            use Codeception\Attribute\{Examples, Incomplete, Skip};
            class KindsCest {
                #[Examples('a'), Examples("\x07")] public function passes(UnitTester $I) { $I->comment('Hello'); $I->seeValue(1, 1); }
                public function differs(UnitTester $I) { $I->seeValue(['a' => 1], ['a' => 2]); }
                public function failsTwice(UnitTester $I) { $I->canSeeValue(1, 2); $I->canSeeValue(3, 4); $I->seeValue(5, 5); }
                public function breaks() { throw new RuntimeException("Out of \x07 <paper>", 5, new LogicException('No trees')); }
                #[Skip('Later')] public function skipped() {}
                #[Incomplete('Soon')] public function incomplete() {}
                public function useless() {}
            }
            PHP);
        $I->writeProjectFile('tests/Unit/PrintsTest.php', '<?php class PrintsTest extends PHPUnit\Framework\TestCase { function testPrints() { echo "Some <output>"; $this->assertTrue(true); } }');
    }

    public function printsEachKind(CliTester $I): void
    {
        $I->runCodecept('run');
        $I->seeFailure();
        $texts = [
            '✔ KindsCest: Passes | "a"', '✖ KindsCest: Differs', '✖ KindsCest: Fails twice 2x[F]', 'E KindsCest: Breaks', 'S KindsCest: Skipped', 'I KindsCest: Incomplete', 'U KindsCest: Useless', '✔ PrintsTest: Prints',
            "There was 1 error:\n1) KindsCest: Breaks\n Test  tests/Unit/KindsCest.php:breaks\n [RuntimeException]", 'Caused by: [LogicException] No trees',
            "There were 3 failures:\n1) KindsCest: Differs", "-    'a' => 1,\n+    'a' => 2,", ' Step  Can see value 1,2', ' Step  Can see value 3,4', 'at tests/Unit/KindsCest.php:5',
            'Html: ', "ERRORS!\nTests: 9, Assertions: 7, Errors: 1, Failures: 3, Skipped: 1, Incomplete: 1, Useless: 1.",
        ];
        foreach ($texts as $text) {
            $I->seeInOutput($text);
        }
        $I->dontSeeInOutput('Later');
        $I->runCodecept('run', '-v', '--no-artifacts');
        $I->seeInOutput('Later');
        $I->seeInOutput('Soon');
        $I->seeInOutput('Modules: Seer');
        $I->dontSeeInOutput('Html: ');
    }

    public function showsAsMuchOfATraceAsIsAskedFor(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/DeepCest.php', '<?php class DeepCest { public function deep() { $this->dive(20); } private function dive($n) { $n ? $this->dive($n - 1) : throw new Exception("Bottom"); } }');
        $I->runCodecept('run', 'Unit', 'DeepCest');
        $I->seeInOutput('#10  tests/Unit/DeepCest.php:1');
        $I->dontSeeInOutput('#11');
        $I->dontSeeInOutput('TestRunner.php');
        $I->runCodecept('run', 'Unit', 'DeepCest', '-vvv');
        $I->seeInOutput('#21  tests/Unit/DeepCest.php:1');
        $I->seeInOutput('TestRunner.php');
    }

    public function linksToTheEditor(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'KindsCest:differs', '-o', "settings: editor_url: 'edit://%%file%%?line=%%line%%'");
        $I->seeInOutput(' Test  edit:///');
        $I->assertSame(3, substr_count($I->grabOutput(), 'tests/Unit/KindsCest.php?line=5'), 'test, step and trace');
    }

    public function writesJUnitReports(CliTester $I): void
    {
        $I->runCodecept('run', '--xml', '--phpunit-xml', 'other.xml');
        $I->seeInOutput('JUNIT XML report generated in file://');
        $xml = simplexml_load_string($I->grabProjectFile('out/report.xml'));
        $suite = $xml->testsuite;
        $attributes = static fn(\SimpleXMLElement $element, string ...$names) => array_map(static fn($name) => (string) $element[$name], $names);
        $I->assertSame(['Unit', '9', '7', '1', '2', '2', '1'], $attributes($suite, 'name', 'tests', 'assertions', 'errors', 'failures', 'skipped', 'useless'));
        $case = static fn(string $name) => $suite->xpath("testcase[@name='$name']")[0];
        $I->assertCount(2, $suite->xpath("testcase[@name='passes']"));
        $I->assertSame(['KindsCest', 'differs', '1'], $attributes($case('differs'), 'class', 'feature', 'assertions'));
        $I->assertStringEndsWith('tests/Unit/KindsCest.php', (string) $case('differs')['file']);
        $failure = (string) $case('differs')->failure;
        foreach (["KindsCest::differs\nFailed asserting that two arrays are identical.", '--- Expected', "-    'a' => 1", 'tests/Unit/KindsCest.php:5'] as $text) {
            $I->assertStringContainsString($text, $failure);
        }
        $I->assertCount(2, $case('failsTwice')->failure);
        $I->assertStringContainsString("RuntimeException: Out of ? <paper>", (string) $case('breaks')->error);
        $I->assertSame('RuntimeException', (string) $case('breaks')->error['type']);
        $I->assertCount(1, $case('skipped')->skipped);
        $I->assertSame('Useless Test', (string) $case('useless')->error);
        $I->assertSame('Some <output>', (string) $case('testPrints')->{'system-out'});

        $xml = simplexml_load_string($I->grabProjectFile('out/other.xml'));
        $I->assertSame(['KindsCest', '8', '2'], $attributes($xml->testsuite->testsuite[0], 'name', 'tests', 'failures'));
        $I->assertSame(['PrintsTest', '1', '0'], $attributes($xml->testsuite->testsuite[1], 'name', 'tests', 'failures'));
    }

    public function leavesOutWhatIsNotPartOfTheSchema(CliTester $I): void
    {
        $I->runCodecept('run', '--xml', '-o', 'settings: strict_xml: true');
        $report = $I->grabProjectFile('out/report.xml');
        $I->assertStringNotContainsString('useless="', $report);
        $I->assertStringNotContainsString('feature="', $report);
    }

    public function writesAPage(CliTester $I): void
    {
        $I->runCodecept('run', '--html');
        $document = \Dom\HTMLDocument::createFromString($I->grabProjectFile('out/report.html'), LIBXML_NOERROR | \Dom\HTML_NO_DEFAULT_NS);
        $xpath = new \Dom\XPath($document);
        $text = static fn(string $query) => trim(preg_replace('~\s+~', ' ', $xpath->evaluate("string($query)")));
        $I->assertStringContainsString('FAILED', $text('//h1'));
        foreach (['Success' => 3, 'Failed' => 3, 'Error' => 1, 'Skipped' => 1, 'Incomplete' => 1, 'Useless' => 1] as $kind => $count) {
            $I->assertSame((string) $count, $text("//td[@class='scenario{$kind}Value']"), $kind);
            $rows = $xpath->query("//div[@class='layout']/table/tbody/tr[@class='scenarioRow scenario$kind']")->length;
            $I->assertSame(2 * ($kind === 'Failed' ? 2 : $count), $rows, 'a test has two rows, no matter how often it fails');
        }
        $differs = $text("//tr[contains(., 'Differs')]/following-sibling::tr[1]");
        $I->assertStringContainsString("- 'a' => 1, + 'a' => 2,", $differs);
        $I->assertSame('pages/fail.html', $xpath->evaluate("string(//tr[contains(., 'Differs')]/following-sibling::tr[1]//a/@href)"));
        $I->assertSame(2, $xpath->query("//tr[contains(., 'Fails twice')]/following-sibling::tr[1]//div[contains(@class, 'failedStep')]")->length);
        $I->assertStringContainsString('<paper>', $text("//tr[contains(., 'Breaks')]/following-sibling::tr[1]//pre"));
    }

    public function printsALinePerTest(CliTester $I): void
    {
        $I->runCodecept('run', '--report');
        $I->seeFailure();
        $I->seeInOutput(str_pad('KindsCest: Differs', 75, '.') . 'FAIL');
        $I->seeInOutput(str_pad('KindsCest: Breaks', 75, '.') . 'ERROR');
        $I->assertSame(1, substr_count($I->grabOutput(), 'KindsCest: Fails twice'));
        $I->seeInOutput("Codeception Results\nSuccessful: 3. Failed: 4. Incomplete: 1. Skipped: 1. Useless: 1.");
        $I->dontSeeInOutput('Time:');
    }

    #[Examples('--html')]
    #[Examples('--xml')]
    public function failsWhenAReportCannotBeWritten(CliTester $I, Example $example): void
    {
        $I->runCodecept('run', 'Unit', 'PrintsTest', $example[0], '/proc/nothing/report');
        $I->seeFailure();
        $I->seeInOutput("Can't write the report to /proc/nothing/report");
    }

    public function leavesTheOutputToReplacements(CliTester $I): void
    {
        $I->writeProjectFile('tests/helper.php', $I->grabProjectFile('tests/helper.php') . ' class Machine extends Codeception\Extension implements Codeception\Lib\Interfaces\ConsolePrinter { static $events = ["result.print.after" => "end"]; function end($e) { $this->writeln(["tests " . $e->getResult()->testCount(), "failures " . count($e->getResult()->failures()) . ", errors " . $e->getResult()->errorCount()]); $this->output->message("env %s, %s", json_encode($this->options["env"]), $this->options["shuffle"] ? "shuffled" : "in order")->style("info")->append("!")->writeln(); } }');
        $I->runCodecept('run', '-e', 'Machine');
        $I->assertStringEndsWith("\ntests 9\nfailures 3, errors 1\nenv null, in order!\n", $I->grabOutput());
        $I->dontSeeInOutput('Time:');
        $I->dontSeeInOutput('✔');
        $I->runCodecept('run', '-o', 'settings: silent: true');
        $I->dontSeeInOutput('Time:');
        $I->dontSeeInOutput('✔');
    }

    public function reportsDeprecationsAndTurnsOtherErrorsIntoExceptions(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/PhpCest.php', <<<'PHP'
            <?php class PhpCest {
                public function deprecated() { trigger_error('old', E_USER_DEPRECATED); @trigger_error('silenced', E_USER_DEPRECATED); }
                public function silencedWarning() { @trigger_error('unheard', E_USER_WARNING); }
                public function warning() { trigger_error('careful', E_USER_WARNING); }
                public function notice() { trigger_error('look', E_USER_NOTICE); }
            }
            PHP);
        $I->runCodecept('run', 'Unit', 'PhpCest');
        $I->seeInOutput('DEPRECATION: old');
        $I->seeInOutput('DEPRECATION: silenced');
        $I->dontSeeInOutput('unheard');
        $I->seeInOutput('[Codeception\Exception\Warning] careful at ');
        $I->seeInOutput('[Codeception\Exception\Notice] look at ');
        $I->seeInOutput('Errors: 2, Useless: 2');
        $I->runCodecept('run', 'Unit', 'PhpCest:deprecated', '-o', 'suites: Unit: convert_deprecations_to_exceptions: true');
        $I->seeInOutput('[Codeception\Exception\Deprecation] old');
    }
}

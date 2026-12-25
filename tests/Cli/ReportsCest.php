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
                public function useless(UnitTester $I) { $I->comment('Thinking'); }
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
            "Scenario Steps:\n\n 1. // Thinking\n", 'Html: ', "ERRORS!\nTests: 9, Assertions: 7, Errors: 1, Failures: 3, Skipped: 1, Incomplete: 1, Useless: 1.",
        ];
        foreach ($texts as $text) {
            $I->seeInOutput($text);
        }
        $I->dontSeeInOutput('Later');
        $I->seeInOutput('run with `-v` to get more info');
        $I->runCodecept('run', '-v', '--no-artifacts');
        $I->seeInOutput('Later');
        $I->seeInOutput('Soon');
        $I->dontSeeInOutput('run with `-v`');
        $I->seeInOutput('Modules: Seer');
        $I->dontSeeInOutput('Html: ');
    }

    public function printsNothingElseWhenAllIsWell(CliTester $I): void
    {
        $I->runCodecept('run', 'Unit', 'PrintsTest');
        $I->assertMatchesRegularExpression('~^Codeception PHP Testing Framework .*\n\nUnit Tests \(1\) -+\n✔ PrintsTest: Prints \(\d+\.\d\ds\)\n-{72}\n\nTime: \d\d:\d\d\.\d{3}, Memory: \d+\.\d\d MB\n\nOK \(1 test, 1 assertion\)\n$~', $I->grabOutput());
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
        $I->assertMatchesRegularExpression('~ Test  edit://(/|\w:)~', $I->grabOutput());
        $I->assertSame(3, substr_count(strtr($I->grabOutput(), '\\', '/'), 'tests/Unit/KindsCest.php?line=5'), 'test, step and trace');
    }

    public function writesJUnitReports(CliTester $I): void
    {
        $I->runCodecept('run', '--xml', '--phpunit-xml', 'other.xml');
        $I->seeInOutput('JUNIT XML report generated in file://');
        $xml = simplexml_load_string($I->grabProjectFile('out/report.xml'));
        $suite = $xml->testsuite;
        $attributes = static fn(\SimpleXMLElement $element, string ...$names) => array_map(static fn(string $name) => (string) $element[$name], $names);
        $I->assertSame(['Unit', '9', '7', '1', '2', '2', '1'], $attributes($suite, 'name', 'tests', 'assertions', 'errors', 'failures', 'skipped', 'useless'));
        $case = static fn(string $name) => $suite->xpath("testcase[@name='$name']")[0];
        $I->assertCount(2, $suite->xpath("testcase[@name='passes']"));
        $I->assertSame(['KindsCest', 'differs', '1'], $attributes($case('differs'), 'class', 'feature', 'assertions'));
        $I->assertSame(['PrintsTest', 'PrintsTest'], $attributes($case('testPrints'), 'class', 'classname'));
        $I->assertStringEndsWith('tests/Unit/KindsCest.php', strtr((string) $case('differs')['file'], '\\', '/'));
        $failure = strtr((string) $case('differs')->failure, '\\', '/');
        foreach (["KindsCest::differs\nFailed asserting that two arrays are identical.", '--- Expected', "-    'a' => 1", 'tests/Unit/KindsCest.php:5'] as $text) {
            $I->assertStringContainsString($text, $failure);
        }
        $I->assertCount(2, $case('failsTwice')->failure);
        $I->assertStringContainsString('RuntimeException: Out of ? <paper>', (string) $case('breaks')->error);
        $I->assertSame('RuntimeException', (string) $case('breaks')->error['type']);
        $I->assertCount(1, $case('skipped')->skipped);
        $I->assertSame('Useless Test', (string) $case('useless')->error);
        $I->assertSame('Some <output>', (string) $case('testPrints')->{'system-out'});

        $xml = simplexml_load_string($I->grabProjectFile('out/other.xml'));
        $I->assertSame(['Unit', '9', '7', '1', '2', '2', '1'], $attributes($xml->testsuite, 'name', 'tests', 'assertions', 'errors', 'failures', 'skipped', 'useless'));
        $I->assertSame('differs', (string) $xml->xpath('//testcase[@name="differs"]')[0]['feature']);
        $I->assertSame(['KindsCest', '8', '2'], $attributes($xml->testsuite->testsuite[0], 'name', 'tests', 'failures'));
        $I->assertSame(['PrintsTest', '1', '0'], $attributes($xml->testsuite->testsuite[1], 'name', 'tests', 'failures'));
    }

    public function namesClassesLikePhpUnit(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/Shop/BuyCest.php', '<?php namespace Tests\Shop; class BuyCest { function buys() {} }');
        $I->writeProjectFile('tests/Unit/Shop/SellTest.php', '<?php namespace Tests\Shop; class SellTest extends \Codeception\Test\Unit { function testSells() { $this->assertTrue(true); } }');
        $I->writeProjectFile('tests/Unit/Shop/LeaveCept.php', '<?php $I = new UnitTester($scenario);');
        $I->writeProjectFile('tests/Unit/Shop/enter.feature', "Feature: Shop\n Scenario: enters");
        $I->runCodecept('run', 'Unit', 'Shop', '--xml', '--phpunit-xml', '-o', 'settings: strict_xml: true');
        foreach (['report.xml', 'phpunit-report.xml'] as $file) {
            $names = [];
            foreach (simplexml_load_string($I->grabProjectFile("out/$file"))->xpath('//testcase') as $case) {
                $names[(string) $case['name']] = (string) ($case['classname'] ?? 'none');
            }
            ksort($names);
            $I->assertSame(['Leave' => 'none', 'Shop: enters' => 'none', 'buys' => 'Tests.Shop.BuyCest', 'testSells' => 'Tests.Shop.SellTest'], $names);
        }
    }

    public function showsReportsThatAreNoFiles(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/RestCest.php', <<<'PHP'
            <?php class RestCest {
                function fails(Codeception\Scenario $scenario) {
                    foreach (['body' => '{"error":"no <user>"}', 'list' => ['a' => 1], 'none' => null, 'binary' => "\xFF<b>"] as $type => $report) {
                        $scenario->getMetadata()->addReport($type, $report);
                    }
                    throw new Exception('failed');
                }
                function passes() {}
            }
            PHP);
        $I->runCodecept('run', 'Unit', 'RestCest', '--html');
        $I->seeInOutput('Tests: 2, Assertions: 0, Errors: 1');
        $I->seeInOutput("Body: {\"error\":\"no <user>\"}\nList: {\"a\":1}\nNone: null\nBinary: \xFF<b>");
        $page = \Dom\HTMLDocument::createFromString($I->grabProjectFile('out/report.html'), LIBXML_NOERROR);
        $I->assertSame('{"error":"no <user>"}', $page->querySelectorAll('.scenarioError pre')[1]->textContent);
        $I->assertCount(1, $page->querySelectorAll('.scenarioError a'), 'only the page that the module adds is a file');
    }

    public function keepsWhatTestsPrintInATerminal(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/EchoCest.php', <<<'PHP'
            <?php class EchoCest {
                function silent() {}
                function line() { echo 'awesome'; }
                function lines() { echo "one\ntwo\n"; }
                function soft(UnitTester $I) { $I->canSeeValue(1, 2); echo 'awesome'; }
                function renamed(Codeception\Scenario $scenario) { $scenario->setFeature('new'); echo 'awesome'; }
            }
            PHP);
        $I->runCodeceptInATerminal('run', 'Unit', 'EchoCest', '-o', 'settings: report_useless_tests: false');
        $output = preg_replace(['~\e\[[\d;]*m~', '~0\.\d\ds~'], ['', '0.00s'], $I->grabOutput());
        foreach (
            [
                "\e[?7l- EchoCest: Silent (-.--s) \e[?7h\r✔ EchoCest: Silent (0.00s)\n",
                "\e[?7l- EchoCest: Line (-.--s) \e[?7hawesome\r✔ EchoCest: Line (0.00s)\n",
                "\e[?7l- EchoCest: Lines (-.--s) \e[?7hone\ntwo\n\r✔ EchoCest: Lines (0.00s)\n",
                "\e[?7l- EchoCest: Soft (-.--s) \e[?7hawesome\r\e[4@✖ EchoCest: Soft [F] (0.00s)\n",
                "\e[?7l- EchoCest: Renamed (-.--s) \e[?7hawesome\r\e[4P✔ EchoCest: New (0.00s)\n",
            ] as $text
        ) {
            $I->assertStringContainsString($text, $output);
        }
        $I->runCodecept('run', 'Unit', 'EchoCest', '--colors');
        $I->dontSeeInOutput('-.--');
        $I->dontSeeInOutput("\r");
    }

    public function leavesOutWhatIsNotPartOfTheSchema(CliTester $I): void
    {
        $I->runCodecept('run', '--xml', '--phpunit-xml', '-o', 'settings: strict_xml: true');
        foreach (['report.xml', 'phpunit-report.xml'] as $file) {
            $report = $I->grabProjectFile("out/$file");
            $I->assertSame(9, substr_count($report, '<testcase '));
            $I->assertStringNotContainsString('useless="', $report);
            $I->assertStringNotContainsString('feature="', $report);
        }
    }

    public function groupsTheStepsOfEachCall(CliTester $I): void
    {
        $I->writeProjectFile('tests/helper.php', $I->grabProjectFile('tests/helper.php') . ' class Shop { function __construct(private UnitTester $I) {} function buys() { $this->I->seeValue(1, 1); } function pays() { $this->buys(); $this->I->comment("paid"); } }');
        $I->writeProjectFile('tests/Unit/ShopCest.php', "<?php class ShopCest { function shops(UnitTester \$I, Shop \$shop) {\n\$shop->buys();\n\$shop->buys();\n\$shop->pays();\n\$I->comment('out'); } }");
        $I->runCodecept('run', 'Unit', 'ShopCest', '--html');
        $page = \Dom\HTMLDocument::createFromString($I->grabProjectFile('out/report.html'), LIBXML_NOERROR);
        $steps = array_map(static fn(\Dom\Element $step) => ($step->closest('.substeps') ? '> ' : '') . trim($step->textContent), iterator_to_array($page->querySelectorAll('.stepName')));
        $I->assertSame(['Shop: buys', '> I see value 1,1', 'Shop: buys', '> I see value 1,1', 'Shop: pays', '> I see value 1,1', '> paid', 'out'], $steps);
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
        $I->seeInOutput("Codeception Results\nSuccessful: 3. Failed: 3. Incomplete: 1. Skipped: 1. Useless: 1.");
        $I->dontSeeInOutput('Time:');
    }

    #[Examples('--html')]
    #[Examples('--xml')]
    public function failsWhenAReportCannotBeWritten(CliTester $I, Example $example): void
    {
        $I->runCodecept('run', 'Unit', 'PrintsTest', $example[0], '../tests/helper.php/report');
        $I->seeFailure();
        $I->assertMatchesRegularExpression("~Can't write the report to \S+helper\.php/report~", $I->grabOutput());
    }

    public function leavesTheOutputToReplacements(CliTester $I): void
    {
        $I->writeProjectFile('tests/helper.php', $I->grabProjectFile('tests/helper.php') . ' class Machine extends Codeception\Extension implements Codeception\Lib\Interfaces\ConsolePrinter { static $events = ["result.print.after" => "end"]; function end($e) { $this->writeln(["tests " . $e->getResult()->testCount(), "failures " . count($e->getResult()->failures()) . ", errors " . $e->getResult()->errorCount()]); $this->output->message("env %s, %s", json_encode($this->options["env"]), $this->options["shuffle"] ? "shuffled" : "in order")->style("info")->append("!")->writeln(); } }');
        $I->runCodecept('run', '-e', 'Machine');
        $I->assertStringEndsWith("\ntests 9\nfailures 3, errors 1\nenv null, in order!\n", $I->grabOutput());
        $I->dontSeeInOutput('Time:');
        $I->dontSeeInOutput('✔');
        $I->runCodecept('run', '-o', 'settings: silent: true');
        $I->seeFailure();
        $I->assertMatchesRegularExpression('~^Codeception PHP Testing Framework .*\n$~', $I->grabOutput());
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

    public function tellsFilesAndDataSetsApart(CliTester $I): void
    {
        $I->amInAProject('suites: {Unit: {actor: UnitTester}}');
        $I->writeProjectFile('tests/Unit/ACest.php', '<?php class ACest { #[Codeception\Attribute\Examples("x"), Codeception\Attribute\Examples("y")] function a() { throw new Exception("broken"); } }');
        foreach (['one', 'two'] as $directory) {
            $I->writeProjectFile("tests/Unit/$directory/SignCept.php", '<?php $I = new UnitTester($scenario);');
        }
        $I->runCodecept('run', '--phpunit-xml', '-o', 'settings: strict_xml: true');
        $xml = simplexml_load_string($I->grabProjectFile('out/phpunit-report.xml'));
        $I->assertSame(['SignCept.php', 'SignCept.php', 'ACest.php'], array_map(static fn($file) => basename((string) $file), $xml->xpath('/testsuites/testsuite/testsuite/@file')));
        $I->assertSame(['ACest::a | "x"', 'ACest::a | "y"'], array_map(static fn($error) => strtok((string) $error, "\n"), $xml->xpath('//error')));
        $I->assertMatchesRegularExpression('~\n(/|\w:)\S+[/\\\\]tests[/\\\\]Unit[/\\\\]ACest\.php:1$~', (string) $xml->xpath('//error')[0]);
    }

    #[Examples('exception', 'throw new Exception("bad");')]
    #[Examples('assertion', 'PHPUnit\Framework\Assert::assertTrue(false);')]
    public function linksToTheLineThatFailed(CliTester $I, Example $example): void
    {
        $I->writeProjectFile('tests/Unit/LineCest.php', "<?php class LineCest {\n function a() {\n $example[1]\n } }");
        $I->runCodecept('run', 'Unit', 'LineCest', '-o', "settings: editor_url: 'edit://%%file%%?line=%%line%%'");
        $I->assertMatchesRegularExpression('~ Test  edit://\S+[/\\\\]LineCest.php\?line=3~', $I->grabOutput());
    }

    public function warnsNoMatterWhoPrintsTheResults(CliTester $I): void
    {
        $I->writeProjectFile('tests/Unit/EnvCest.php', '<?php class EnvCest { /** @env mars */ function a() {} }');
        $I->runCodecept('run', '--report');
        $I->seeInOutput('Environment mars was not configured');
    }
}

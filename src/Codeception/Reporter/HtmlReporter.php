<?php

declare(strict_types=1);

namespace Codeception\Reporter;

use Codeception\Event\FailEvent;
use Codeception\Event\PrintResultEvent;
use Codeception\Event\SuiteEvent;
use Codeception\Event\TestEvent;
use Codeception\Events;
use Codeception\Exception\ConfigurationException;
use Codeception\Internal\Report\ConsoleReport;
use Codeception\Internal\Status;
use Codeception\Lib\Console\Output;
use Codeception\Step;
use Codeception\Step\Meta;
use Codeception\Test\Cest;
use Codeception\Test\Descriptor;
use Codeception\Test\Interfaces\ScenarioDriven;
use Codeception\TestInterface;
use Codeception\Util\PathResolver;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class HtmlReporter implements EventSubscriberInterface
{
    private const array KINDS = [
        'success' => ['Success', 'Successful', 'Successful scenarios:'],
        'failure' => ['Failed', 'Failed', 'Failed scenarios:'],
        'error' => ['Error', 'Errors', 'Errored scenarios:'],
        'skipped' => ['Skipped', 'Skipped', 'Skipped scenarios:'],
        'incomplete' => ['Incomplete', 'Incomplete', 'Incomplete scenarios:'],
        'useless' => ['Useless', 'Useless', 'Useless scenarios:'],
    ];

    private const string PAGE = <<<'HTML'
        <!DOCTYPE html>
        <html lang="en"><head><meta charset="utf-8"><title>Codeception Results</title><style>
        body{font:15px/1.5 system-ui,sans-serif;max-width:70rem;margin:0 auto;padding:1rem;color:#222}
        #toolbar-filter{position:sticky;top:0;display:flex;gap:.5rem;list-style:none;margin:0;padding:.5rem 0;background:#fff}
        #toolbar-filter a{padding:.2rem .7rem;border-radius:1rem;background:#eee;color:inherit;text-decoration:none}
        #toolbar-filter a.disabled{opacity:.4}
        table{border-collapse:collapse;width:100%%}td{padding:.1rem .5rem;vertical-align:top}
        .scenarioRow p{margin:.2rem 0;padding:.2rem .7rem;border-left:4px solid #3a3;background:#f7f7f7;cursor:pointer}
        p.scenarioFailed,p.scenarioError{border-color:#c33}p.scenarioSkipped,p.scenarioIncomplete,p.scenarioUseless{border-color:#db3}
        .stepName{padding-left:1.5rem}.substeps .stepName{padding-left:3rem}.failedStep{color:#c33;font-weight:600}
        pre{white-space:pre-wrap;margin:.3rem 1.5rem}small{color:#777}
        </style></head><body>
        <ul id="toolbar-filter"><li><a href="#" title="Show all">&#9711;</a></li>%4$s</ul>
        <div class="layout">
        <h1>Codeception Results <small><span style="color: %1$s">%2$s</span> (%3$.2Fs)</small></h1>
        <table>
        %5$s<tr>
        <td><h2>Summary</h2>
        <div id="stepContainerSummary"><table>
        %6$s</table></div></td>
        </tr>
        </table>
        </div>
        <script>
        function showHide(id){const steps=document.getElementById('stepContainer'+id);steps.hidden=!steps.hidden}
        const links=[...document.querySelectorAll('#toolbar-filter a')],[all,...kinds]=links;
        const isOn=a=>!a.classList.contains('disabled');
        links.forEach(a=>a.onclick=event=>{
          event.preventDefault();
          // the first choice hides everything else, further ones add to it
          if(a===all)kinds.forEach(k=>k.classList.remove('disabled'));
          else if(kinds.every(isOn))kinds.forEach(k=>k.classList.toggle('disabled',k!==a));
          else a.classList.toggle('disabled');
          kinds.forEach(k=>document.querySelectorAll('tr.scenarioRow.'+k.dataset.kind).forEach(r=>r.style.display=isOn(k)?'':'none'))
        });
        </script></body></html>

        HTML;

    private readonly int|float $start;

    /** @var string[] */
    private array $rows = [];

    private ?TestInterface $test = null;

    private int $count = 0;

    /** @var \Throwable[] */
    private array $fails = [];

    /** @param array{html: string} $options */
    public function __construct(private readonly array $options, private readonly Output $output)
    {
        $this->start = hrtime(true);
    }

    public static function getSubscribedEvents(): array
    {
        return [
            Events::SUITE_BEFORE => 'beforeSuite',
            Events::TEST_SUCCESS => 'testSuccess',
            Events::TEST_FAIL => 'testFailure',
            Events::TEST_ERROR => 'testError',
            Events::TEST_SKIPPED => 'testSkipped',
            Events::TEST_INCOMPLETE => 'testIncomplete',
            Events::TEST_USELESS => 'testUseless',
        ];
    }

    public function beforeSuite(SuiteEvent $event): void
    {
        $this->rows[] = '<tr><td><h3>' . htmlspecialchars(ucfirst($event->getSuite()->getName())) . " Tests</h3></td></tr>\n";
    }

    public function testSuccess(TestEvent $event): void
    {
        $this->addTest($event, Status::Success);
    }

    public function testFailure(FailEvent $event): void
    {
        $this->addTest($event, Status::Failure);
    }

    public function testError(FailEvent $event): void
    {
        $this->addTest($event, Status::Error);
    }

    public function testSkipped(FailEvent $event): void
    {
        $this->addTest($event, Status::Skipped);
    }

    public function testIncomplete(FailEvent $event): void
    {
        $this->addTest($event, Status::Incomplete);
    }

    public function testUseless(FailEvent $event): void
    {
        $this->addTest($event, Status::Useless);
    }

    private function addTest(TestEvent $event, Status $status): void
    {
        $test = $event->getTest();
        if ($test === $this->test) {
            array_pop($this->rows);
        } else {
            $this->fails = [];
            $this->test = $test;
            $this->count++;
        }
        $fails = [...$test->getMetadata()->softFailures, ...$event instanceof FailEvent ? [$event->getFail()] : [], ...$test instanceof Cest ? $test->hookFailures : []];
        foreach ($fails as $fail) {
            $this->fails[spl_object_id($fail)] = $fail;
        }
        $kind = self::KINDS[$status->value][0];
        $details = self::renderSteps($test instanceof ScenarioDriven ? $test->getScenario()->getSteps() : []);
        foreach ($this->fails as $fail) {
            $details .= '<pre>' . htmlspecialchars(trim(ConsoleReport::describe($fail))) . "</pre>\n";
        }
        foreach ($test->getMetadata()->getReports() as $type => $report) {
            $report = ConsoleReport::textOf($report);
            $address = $this->addressOf($report);
            if ($address === null) {
                $details .= '<div>' . htmlspecialchars("$type:") . '<pre>' . htmlspecialchars($report) . "</pre></div>\n";
                continue;
            }
            $file = htmlspecialchars($address);
            $details .= match ($type) {
                'html' => "<div>See <a href='$file' target='_blank'>HTML snapshot</a> of a failed page</div>\n",
                'png' => "<div><img src=\"$file\" alt=\"Failed page\" width=\"100%\"></div>\n",
                default => "<div><a href=\"$file\">" . htmlspecialchars((string) $type) . "</a></div>\n",
            };
        }
        [$class, $name] = explode(': ', Descriptor::getTestAsString($test), 2) + [1 => ''];
        $title = htmlspecialchars($class) . ' <strong>&raquo;</strong> ' . htmlspecialchars($name) . sprintf(' <small>%.2Fs</small>', $event->getTime());
        $hidden = $status->isDefect() ? '' : ' hidden';
        $this->rows[] = <<<HTML
            <tr class="scenarioRow scenario$kind">
            <td>
            <p class="scenario$kind" onclick="showHide('$this->count')">$title</p>
            </td>
            </tr>
            <tr class="scenarioRow scenario$kind">
            <td>
            <div id="stepContainer$this->count"$hidden>
            $details</div>
            </td>
            </tr>

            HTML;
    }

    private function addressOf(string $report): ?string
    {
        if (preg_match('~^(?:data:|\w+://)\S*$~iD', $report)) {
            return $report;
        }
        $directory = dirname($this->options['html']);
        $path = match (true) {
            strlen($report) > PHP_MAXPATHLEN || preg_match('~[\x00-\x1F]~', $report) => null,
            PathResolver::isPathAbsolute($report), @is_file("$directory/$report") => $report,
            @is_file(codecept_absolute_path($report)) => codecept_absolute_path($report),
            default => null,
        };
        return $path === null ? null : strtr(PathResolver::getRelativeDir($path, $directory), [DIRECTORY_SEPARATOR => '/', '%' => '%25', '#' => '%23', '?' => '%3F']);
    }

    /** @param Step[] $steps */
    private static function renderSteps(array $steps): string
    {
        $html = '';
        $meta = null;
        foreach ($steps as $step) {
            $parent = $step instanceof Meta ? $step : $step->getMetaStep();
            if ($parent !== $meta) {
                $html .= ($meta ? "</div>\n" : '') . ($parent ? self::renderStep($parent) . "<div class=\"substeps \">\n" : '');
                $meta = $parent;
            }
            $html .= $step instanceof Meta ? '' : self::renderStep($step);
        }
        return $html . ($meta ? "</div>\n" : '');
    }

    private static function renderStep(Step $step): string
    {
        return '<div class="stepName ' . ($step->hasFailed() ? 'failedStep' : '') . "\">{$step->getHtml()}</div>\n";
    }

    public function afterResult(PrintResultEvent $event): void
    {
        $result = $event->getResult();
        $toolbar = $summary = '';
        foreach (Status::cases() as $status) {
            [$class, $title, $label] = self::KINDS[$status->value];
            $count = $result->count($status);
            $toolbar .= "<li><a href=\"#\" title=\"$title\" data-kind=\"scenario$class\">" . $status->symbol() . " $count</a></li>";
            $summary .= "<tr><td class=\"scenario$class\">$label</td><td class=\"scenario{$class}Value\"><strong>$count</strong></td></tr>\n";
        }
        [$color, $outcome] = $result->wasSuccessful() ? ['green', 'OK'] : ['red', 'FAILED'];
        $page = sprintf(self::PAGE, $color, $outcome, (hrtime(true) - $this->start) / 1e9, $toolbar, implode('', $this->rows), $summary);
        @file_put_contents($this->options['html'], $page) === false && throw new ConfigurationException("Can't write the report to {$this->options['html']}");
        $this->output->writeln("- <bold>HTML</bold> report generated in file://{$this->options['html']}");
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Extension;

use Codeception\Event\FailEvent;
use Codeception\Event\StepEvent;
use Codeception\Event\TestEvent;
use Codeception\Events;
use Codeception\Exception\ExtensionException;
use Codeception\Extension;
use Codeception\Internal\Files;
use Codeception\Lib\Interfaces\ScreenshotSaver;
use Codeception\Step;
use Codeception\Step\Comment;
use Codeception\Step\Meta;
use Codeception\Util\FileSystem;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Saves a screenshot of each step in acceptance tests and shows them as a slideshow on one HTML page (here's an [example](https://codeception.com/images/recorder.gif)).
 * Works only for suites with WebDriver module enabled.
 *
 * The screenshots are saved to `tests/_output/record_*` directories, open `index.html` to see them as a slideshow.
 *
 * #### Installation
 *
 * Add this to the list of enabled extensions in `codeception.yml` or `Acceptance.suite.yml`:
 *
 * ``` yaml
 * extensions:
 *     enabled:
 *         - Codeception\Extension\Recorder
 * ```
 *
 * #### Configuration
 *
 * * `delete_successful` (default: true) - delete screenshots for successfully passed tests  (i.e. log only failed and errored tests).
 * * `module` (default: WebDriver) - which module for screenshots to use. The module should implement `Codeception\Lib\Interfaces\ScreenshotSaver` interface.
 * * `ignore_steps` (default: []) - array of step names that should not be recorded (given the step passed), * wildcards supported. Meta steps can also be ignored.
 * * `success_color` (default: success) - bootstrap values to be used for color representation for passed tests
 * * `failure_color` (default: danger) - bootstrap values to be used for color representation for failed tests
 * * `error_color` (default: dark) - bootstrap values to be used for color representation for scenarios where an issue occurred while generating a recording
 * * `delete_orphaned` (default: false) - delete recording folders created via previous runs
 * * `include_microseconds` (default: false) - enable microsecond precision for recorded step time details
 *
 * #### Examples:
 *
 * ``` yaml
 * extensions:
 *     enabled:
 *         - Codeception\Extension\Recorder:
 *             delete_successful: false # keep screenshots of successful tests
 *             ignore_steps: [have, grab*]
 * ```
 * #### Skipping recording of steps with annotations
 *
 * It is also possible to skip recording of steps for specified tests by using the `@skipRecording` annotation.
 *
 * ```php
 * /**
 * * @skipRecording login
 * * @skipRecording amOnUrl
 * *\/
 * public function testLogin(AcceptanceTester $I)
 * {
 *     $I->login();
 *     $I->amOnUrl('https://codeception.com');
 * }
 * ```
 */
class Recorder extends Extension
{
    private const array COLORS = [
        'primary' => '#0d6efd', 'secondary' => '#6c757d', 'success' => '#198754', 'danger' => '#dc3545',
        'warning' => '#ffc107', 'info' => '#0dcaf0', 'light' => '#adb5bd', 'dark' => '#212529',
    ];

    private const string PAGE = <<<'HTML'
        <!DOCTYPE html>
        <html lang="en"><head><meta charset="utf-8"><title>%1$s</title><style>
        body{font:16px/1.5 system-ui,sans-serif;margin:0;color:#222}header{background:%2$s;color:#fff;padding:.7rem 1rem}
        figure{display:none;margin:0;text-align:center}figure:target,body:not(:has(figure:target)) figure:first-of-type{display:block}
        img{max-width:100%%;max-height:80vh;border:1px solid #ccc}
        figcaption{padding:.7rem}nav a{padding:0 1rem}.failed{color:#dc3545;font-weight:600}li{margin:.3rem 0}
        </style></head><body><header>%1$s</header>
        %3$s
        <script>
        const slides=[...document.querySelectorAll('figure')];
        addEventListener('keydown',e=>{
          const step={ArrowRight:1,ArrowLeft:-1}[e.key],at=Math.max(0,slides.findIndex(s=>'#'+s.id===location.hash));
          if(step&&slides[at+step])location.hash=slides[at+step].id
        })
        </script></body></html>

        HTML;

    public static array $events = [
        Events::SUITE_BEFORE => 'beforeSuite',
        Events::SUITE_AFTER => 'afterSuite',
        Events::TEST_START => 'before',
        Events::STEP_AFTER => 'afterStep',
        Events::TEST_SUCCESS => 'success',
        Events::TEST_FAIL => 'fail',
        Events::TEST_ERROR => 'fail',
        Events::TEST_END => 'finish',
    ];

    protected array $config = [
        'delete_successful' => true,
        'module' => 'WebDriver',
        'ignore_steps' => [],
        'success_color' => 'success',
        'failure_color' => 'danger',
        'error_color' => 'dark',
        'delete_orphaned' => false,
        'include_microseconds' => false,
    ];

    private ?ScreenshotSaver $camera = null;

    private string $seed = '';

    /** @var string[] */
    private static array $seeds = [];

    /** @var array<string, array<string, array<string, list<array{string, string, string}>>>> by directory, suite and file */
    private static array $recordings = [];

    private string $directory = '';

    /** @var list<array{file: string, step: string, time: string, failed: bool}> */
    private array $slides = [];

    private ?string $color = null;

    /** @var string[] */
    private array $problems = [];

    /** @var string[] */
    private array $messages = [];

    private bool $hasFailed = false;

    /** @var string[] */
    private array $ignoredSteps = [];

    public function beforeSuite(): void
    {
        $this->camera = null;
        if (!$this->hasModule($this->config['module'])) {
            $this->writeln("Recorder is disabled, module {$this->config['module']} is not available");
            return;
        }
        $module = $this->getModule($this->config['module']);
        $module instanceof ScreenshotSaver || throw new ExtensionException($this, "Module {$this->config['module']} doesn't implement " . ScreenshotSaver::class);
        $this->camera = $module;
        self::$seeds[] = $this->seed = uniqid();
        $this->writeln("Recorder saves screenshots to {$this->getLogDir()}record_{$this->seed}_{filename}_{testname}[_{example}]");
        if ($this->config['delete_orphaned']) {
            $orphaned = array_filter(
                Files::matching($this->getLogDir(), 'record_*'),
                static fn(string $path) => is_dir($path) && preg_match('~^record_([\da-f]{13})_~', basename($path), $match) && !in_array($match[1], self::$seeds, true),
            );
            array_map(FileSystem::deleteDir(...), $orphaned);
        }
    }

    public function before(TestEvent $event): void
    {
        $this->slides = $this->problems = [];
        $this->color = null;
        $this->hasFailed = false;
        $this->directory = "record_{$this->seed}_{$this->getTestName($event)}";
        if (is_dir($this->getLogDir() . $this->directory)) { // of a file with the same name in another directory
            $this->directory .= '_' . substr(md5($event->getTest()->getMetadata()->getFilename()), 0, 8);
        }
        $masks = [...$this->config['ignore_steps'], ...$event->getTest()->getMetadata()->getParam('skipRecording') ?? []];
        $this->ignoredSteps = array_map(strtolower(...), $masks);
    }

    public function afterStep(StepEvent $event): void
    {
        $step = $event->getStep();
        if ($step instanceof Comment || $step instanceof Meta || (!$step->hasFailed() && ($this->isIgnored($step) || $this->isIgnored($step->getMetaStep())))) {
            return;
        }
        $this->record($step->getSentence(), $step->hasFailed(), $event);
    }

    private function isIgnored(?Step $step): bool
    {
        return $step && array_any($this->ignoredSteps, static fn(string $mask) => fnmatch($mask, strtolower($step->getAction())));
    }

    private function record(string $step, bool $hasFailed, TestEvent|StepEvent $event): void
    {
        if (!$this->camera) {
            return;
        }
        $path = $this->getLogDir() . $this->directory;
        is_dir($path) || mkdir($path, 0o777, true);
        $file = sprintf('%03d.png', count($this->slides));
        try {
            $this->camera->_saveScreenshot("$path/$file");
        } catch (\Throwable $e) {
        }
        if (!is_file("$path/$file")) {
            $this->problems[] = "Unable to capture a screenshot for {$event->getTest()->toString()}: $step" . (isset($e) ? " ({$e->getMessage()})" : '');
        }
        $time = new \DateTimeImmutable()->format($this->config['include_microseconds'] ? 'Y-m-d\TH:i:s.uP' : DATE_ATOM);
        $this->slides[] = ['file' => $file, 'step' => $step, 'time' => $time, 'failed' => $hasFailed];
    }

    public function success(TestEvent $event): void
    {
        $this->color = $this->config['success_color'];
    }

    public function fail(FailEvent $event): void
    {
        if ($this->directory === '') {
            return;
        }
        $this->color = $this->config['failure_color'];
        $this->hasFailed = true;
        $this->slides || $this->record('An unexpected error occurred prior to the first step', hasFailed: true, event: $event);
    }

    public function finish(TestEvent $event): void
    {
        [$directory, $this->directory] = [$this->directory, ''];
        if (!$this->slides) {
            return;
        }
        $path = $this->getLogDir() . $directory;
        if ($this->color === null || ($this->config['delete_successful'] && !$this->hasFailed)) {
            FileSystem::deleteDir($path);
            return;
        }
        $color = $this->problems ? $this->config['error_color'] : $this->color;
        $this->messages = [...$this->messages, ...$this->problems];
        $html = "<p><a href=\"../records.html\">Recorded tests</a></p>\n";
        $last = count($this->slides);
        foreach ($this->slides as $i => $slide) {
            $number = $i + 1;
            $html .= "<figure id=\"$number\"><figcaption" . ($slide['failed'] ? ' class="failed"' : '') . '>' . htmlspecialchars($slide['step']) . " <small>$slide[time]</small>"
                . '<nav>' . ($i ? "<a href=\"#$i\">&larr;</a>" : '') . "$number / $last" . ($number < $last ? '<a href="#' . ($number + 1) . '">&rarr;</a>' : '') . "</nav></figcaption>\n"
                . "<img src=\"$slide[file]\" alt=\"\"></figure>\n";
        }
        file_put_contents("$path/index.html", self::page(htmlspecialchars($event->getTest()->toString()), $color, $html));
        $metadata = $event->getTest()->getMetadata();
        $suite = ucfirst((string) $metadata->getCurrent('suite')) . ($metadata->getCurrent('env') ? " ({$metadata->getCurrent('env')})" : '');
        self::$recordings[$this->getLogDir()][$suite][basename($metadata->getFilename())][] = [self::getTestLabel($event), $color, $directory];
        $metadata->addReport('recorder', "$path/index.html");
    }

    public function afterSuite(): void
    {
        if ($recordings = self::$recordings[$this->getLogDir()] ?? []) {
            $list = '';
            foreach ($recordings as $suite => $files) {
                $list .= '<h2>' . htmlspecialchars($suite) . "</h2>\n";
                foreach ($files as $file => $tests) {
                    $links = array_map(fn(array $test) => "<li><a style=\"color:{$this->color($test[1])}\" href=\"$test[2]/index.html\">$test[0]</a></li>\n", $tests);
                    $list .= '<h3>' . htmlspecialchars($file) . "</h3>\n<ul>\n" . implode('', $links) . "</ul>\n";
                }
            }
            $file = $this->getLogDir() . 'records.html';
            file_put_contents($file, self::page('Recorded tests', 'secondary', $list));
            $this->writeln("Records saved into: file://$file");
        }
        array_map(fn(string $message) => $this->writeln(OutputFormatter::escape($message)), $this->messages);
        $this->messages = [];
    }

    private static function getTestName(TestEvent $event): string
    {
        $safe = static fn(string $name) => preg_replace('~[^\w-]~', '_', $name) ?? $name;
        $metadata = $event->getTest()->getMetadata();
        $name = basename($metadata->getFilename()) . '_' . $safe($metadata->getName());
        $index = (string) $metadata->getIndex();
        if ($metadata->getIndex() !== null) {
            $label = substr($safe($index), 0, 100);
            $name .= "_$label" . ($label === $index ? '' : '_' . substr(md5($index), 0, 8));
        }
        return $name;
    }

    private static function getTestLabel(TestEvent $event): string
    {
        $metadata = $event->getTest()->getMetadata();
        $example = $metadata->getCurrent('example');
        return htmlspecialchars($metadata->getName() . ($example ? ' | ' . new Comment('', $example)->getArgumentsAsString(100) : ''));
    }

    private static function page(string $title, string $color, string $body): string
    {
        return sprintf(self::PAGE, $title, self::color($color), $body);
    }

    private static function color(string $name): string
    {
        return self::COLORS[$name] ?? htmlspecialchars($name);
    }
}

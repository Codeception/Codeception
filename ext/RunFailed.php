<?php

declare(strict_types=1);

namespace Codeception\Extension;

use Codeception\Event\PrintResultEvent;
use Codeception\Event\SuiteEvent;
use Codeception\Events;
use Codeception\Extension;
use Codeception\Internal\TestOrder;
use Codeception\Test\Descriptor;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Saves failed tests into `tests/_output/failed` in order to rerun failed tests.
 *
 * To rerun failed tests just run the `failed` group:
 *
 * ```
 * php codecept run -g failed
 * ```
 *
 * To change failed group name add:
 * ```
 * --override "extensions: config: Codeception\Extension\RunFailed: fail-group: another_group1"
 * ```
 * Remember: If your test run generated a custom-named fail group, add the same override to run this group
 *
 * **This extension is enabled in the `codeception.yml` that `codecept bootstrap` creates.** Otherwise add it there:
 *
 * ``` yaml
 * extensions:
 *     enabled: [Codeception\Extension\RunFailed]
 * ```
 *
 * On each execution failed tests are logged and saved into `tests/_output/failed` file.
 * Tests whose files were deleted in the meantime are removed from this file before the next run.
 */
class RunFailed extends Extension
{
    public static array $events = [Events::SUITE_BEFORE => 'rememberDependencies', Events::RESULT_PRINT_AFTER => 'saveFailed'];

    protected array $config = ['fail-group' => 'failed'];

    /** @var array<string, array{string, string[]}> names and dependencies of tests by signature */
    private array $tests = [];

    public function _initialize(): void
    {
        $file = $this->file();
        $tests = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $existing = array_filter($tests, static fn(string $test) => file_exists(codecept_absolute_path(preg_replace('~(?<!^[A-Za-z]):.*$~s', '', $test) ?? $test)));
        foreach (array_diff($tests, $existing) as $deleted) {
            $this->writeln(OutputFormatter::escape("[RunFailed] Removed deleted test from failed group: $deleted"));
        }
        $existing === $tests || $this->save($existing);
        $this->_reconfigure(['groups' => [$this->config['fail-group'] => codecept_relative_path($file)]]);
    }

    public function saveFailed(PrintResultEvent $event): void
    {
        if ($event->getResult()->testCount() === 0) {
            return;
        }
        $names = [];
        foreach ($event->getResult()->failedTests() as $test) {
            $names[] = Descriptor::getTestFullName($test);
            // without the tests it depends on it would be skipped
            array_push($names, ...$this->dependencies(Descriptor::getTestSignature($test)));
        }
        $this->save($names);
    }

    public function rememberDependencies(SuiteEvent $event): void
    {
        foreach ($event->getSuite()->getTests() as $test) {
            // names are relative to the current project, which may be an included one
            $this->tests[Descriptor::getTestSignature($test)] = [codecept_absolute_path(Descriptor::getTestFullName($test)), TestOrder::dependenciesOf($test)];
        }
    }

    /** @return string[] */
    private function dependencies(string $signature): array
    {
        $names = [];
        $queue = $this->tests[$signature][1] ?? [];
        while (($signature = array_shift($queue)) !== null) {
            if (isset($this->tests[$signature]) && !isset($names[$signature])) {
                [$names[$signature], $next] = $this->tests[$signature];
                $queue = [...$queue, ...$next];
            }
        }
        return array_map(codecept_relative_path(...), array_values($names));
    }

    /** @param string[] $tests */
    private function save(array $tests): void
    {
        if ($tests) {
            file_put_contents($this->file(), implode("\n", array_unique($tests)));
        } elseif (is_file($this->file())) {
            unlink($this->file());
        }
    }

    private function file(): string
    {
        return $this->getLogDir() . $this->config['fail-group'];
    }
}

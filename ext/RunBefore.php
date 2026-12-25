<?php

declare(strict_types=1);

namespace Codeception\Extension;

use Codeception\Events;
use Codeception\Exception\ExtensionException;
use Codeception\Extension;
use Codeception\Internal\Config\Params;

/**
 * Extension for execution of some processes before running tests.
 *
 * Processes can be independent and dependent.
 * Independent processes run independently of each other.
 * Dependent processes run sequentially one by one.
 *
 * Can be configured in suite config:
 *
 * ```yaml
 * # Acceptance.suite.yml
 * extensions:
 *     enabled:
 *         - Codeception\Extension\RunBefore:
 *             - independent_process_1
 *             -
 *                 - dependent_process_1_1
 *                 - dependent_process_1_2
 *             - independent_process_2
 *             -
 *                 - dependent_process_2_1
 *                 - dependent_process_2_2
 * ```
 *
 * HINT: you can use different configurations per environment.
 */
class RunBefore extends Extension
{
    protected static array $events = [Events::SUITE_BEFORE => 'runBefore'];

    public function runBefore(): void
    {
        $processes = [];
        foreach ($this->config as $commands) {
            $commands = array_map(trim(...), (array) $commands);
            $command = PHP_OS_FAMILY === 'Windows' ? implode(" && cd /D \"{$this->getRootDir()}\" && ", $commands) : '(' . implode("\n) && (", $commands) . "\n)";
            $this->output->debug("[RunBefore] Starting $command");
            $log = @tmpfile() ?: $this->createLog();
            $process = proc_open($command, [['null'], $log, $log], $pipes, $this->getRootDir(), Params::environment());
            $processes[] = [implode(' && ', $commands), $process, $log];
        }
        $failure = null;
        foreach ($processes as [$command, $process, $log]) {
            $failure && $process && proc_terminate($process);
            $exitCode = $process ? proc_close($process) : -1;
            rewind($log);
            if ($exitCode !== 0) {
                $failure ??= new ExtensionException($this, "Process failed with exit code $exitCode: $command\n" . stream_get_contents($log));
            }
        }
        $failure && throw $failure;
    }

    /** @return resource */
    private function createLog()
    {
        $file = $this->getLogDir() . uniqid('before') . '.log';
        $log = @fopen($file, 'w+') ?: throw new ExtensionException($this, "Can't create $file");
        @unlink($file);
        return $log;
    }
}

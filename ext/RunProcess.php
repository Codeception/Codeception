<?php

declare(strict_types=1);

namespace Codeception\Extension;

use Codeception\Events;
use Codeception\Exception\ExtensionException;
use Codeception\Extension;
use Codeception\Internal\Config\Params;

/**
 * Extension to start and stop processes per suite.
 * Can be used to start/stop selenium server, chromedriver, etc.
 * Each command is executed only once, at the beginning of the test suite. To execute a command before each test, see [Before/After Attributes](https://codeception.com/docs/AdvancedUsage#BeforeAfter-Attributes).
 *
 * Can be enabled in suite config:
 *
 * ```yaml
 * # Acceptance.suite.yml
 * extensions:
 *     enabled:
 *         - Codeception\Extension\RunProcess:
 *             - chromedriver
 * ```
 *
 * Multiple parameters can be passed as array:
 *
 * ```yaml
 * # Acceptance.suite.yml
 * extensions:
 *     enabled:
 *         - Codeception\Extension\RunProcess:
 *             - php -S 127.0.0.1:8000 -t tests/data/app
 *             - java -jar ~/selenium-server.jar
 * ```
 *
 * In the end of a suite all launched processes will be stopped.
 *
 * To wait for the process to be launched use the `sleep` option. In this case you need configuration to be specified as object:
 *
 * ```yaml
 * extensions:
 *     enabled:
 *         - Codeception\Extension\RunProcess:
 *             0: php -S 127.0.0.1:8000 -t tests/data/app
 *             1: java -jar ~/selenium-server.jar
 *             sleep: 5 # wait 5 seconds for the processes to boot
 * ```
 *
 * HINT: You can use different configurations per environment.
 */
class RunProcess extends Extension
{
    private const int SECONDS_TO_STOP = 10;

    protected static array $events = [Events::SUITE_BEFORE => 'startProcesses', Events::SUITE_AFTER => 'stopProcesses'];

    protected array $config = ['sleep' => 0];

    /** @var list<array{string, resource, resource}> command, process and its output */
    private array $processes = [];

    public function _initialize(): void
    {
        register_shutdown_function($this->stopProcesses(...));
    }

    public function startProcesses(): void
    {
        $this->stopProcesses();
        foreach (array_filter($this->config, static fn(mixed $command, int|string $key) => is_int($key) && $command, ARRAY_FILTER_USE_BOTH) as $command) {
            $command = trim($command);
            $isSimple = PHP_OS_FAMILY !== 'Windows' && preg_match('~^(?!exec )[\w./-]+(?: [^&|;<>()`\n]*)?$~', $command);
            $printed = tmpfile() ?: throw new ExtensionException($this, "Can't create a temporary file");
            $process = proc_open($isSimple ? "exec $command" : $command, [['pipe', 'r'], $printed, $printed], $pipes, $this->getRootDir(), Params::environment());
            $process || throw new ExtensionException($this, "Can't start: $command");
            $this->processes[] = [$command, $process, $printed];
            $this->output->debug("[RunProcess] Starting $command");
        }
        usleep((int) ($this->config['sleep'] * 1_000_000));
        foreach ($this->processes as [$command, $process, $printed]) {
            $status = proc_get_status($process);
            if (!$status['running'] && $status['exitcode'] !== 0) {
                rewind($printed);
                $lines = array_slice(explode("\n", trim(stream_get_contents($printed) ?: '')), -3);
                $this->output->line("[RunProcess] Process terminated: $command\n  " . implode("\n  ", $lines), 'pending');
            }
        }
    }

    public function stopProcesses(): void
    {
        foreach (array_reverse($this->processes) as [$command, $process]) {
            if (($status = proc_get_status($process))['running']) {
                $this->output->debug("[RunProcess] Stopping $command");
                self::stop($process, $status['pid']);
            }
            proc_close($process);
        }
        $this->processes = [];
    }

    /** @param resource $process */
    private static function stop($process, int $pid): void
    {
        $signal = static function (int $signal) use ($process, $pid): void {
            shell_exec(PHP_OS_FAMILY === 'Windows' ? "taskkill /F /T /PID $pid 2>NUL" : "(pkill -$signal -P $pid || kill -$signal $(cat /proc/$pid/task/$pid/children)) 2>/dev/null");
            proc_terminate($process, $signal);
        };
        $signal(15);
        for ($start = hrtime(true); proc_get_status($process)['running']; usleep(10_000)) {
            if (hrtime(true) - $start > self::SECONDS_TO_STOP * 1e9) {
                $signal(9);
                return;
            }
        }
    }
}

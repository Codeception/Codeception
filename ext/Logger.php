<?php

declare(strict_types=1);

namespace Codeception\Extension;

use Codeception\Event\FailEvent;
use Codeception\Event\PrintResultEvent;
use Codeception\Event\StepEvent;
use Codeception\Event\SuiteEvent;
use Codeception\Event\TestEvent;
use Codeception\Events;
use Codeception\Exception\ConfigurationException;
use Codeception\Extension;
use Codeception\Test\Descriptor;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Logger as Monolog;

/**
 * Log suites/tests/steps using Monolog library.
 * Monolog should be installed additionally by Composer.
 *
 * ```
 * composer require monolog/monolog
 * ```
 *
 * Codeception's core/internal stuff is logged into `tests/_output/codeception.log`.
 * Test suites' steps are logged into `tests/_output/<suite_name>-<rotation_date>.log`.
 *
 * To enable this extension add to your `codeception.yml`:
 *
 * ``` yaml
 * extensions:
 *     enabled: [Codeception\Extension\Logger]
 * ```
 *
 * #### Config
 *
 * * `max_files` (default: 3) - how many log files to keep
 *
 */
class Logger extends Extension
{
    public static array $events = [
        Events::SUITE_BEFORE => 'beforeSuite',
        Events::SUITE_AFTER => 'afterSuite',
        Events::TEST_START => 'beforeTest',
        Events::TEST_SUCCESS => 'testSuccess',
        Events::TEST_FAIL => 'testFail',
        Events::TEST_ERROR => 'testError',
        Events::TEST_INCOMPLETE => 'testIncomplete',
        Events::TEST_SKIPPED => 'testSkipped',
        Events::TEST_USELESS => 'testUseless',
        Events::STEP_BEFORE => 'beforeStep',
        Events::RESULT_PRINT_AFTER => 'finish',
    ];

    protected array $config = ['max_files' => 3];

    protected static ?Monolog $logger = null;

    private Monolog $core;

    private ?RotatingFileHandler $file = null;

    private string $directory = '';

    private string $suite = '';

    public function _initialize(): void
    {
        class_exists(Monolog::class) || throw new ConfigurationException('Logger extension requires Monolog library to be installed: composer require --dev monolog/monolog');
        $this->directory = $this->getLogDir();
        self::$logger = $this->core = new Monolog('Codeception', [$this->open('codeception')]);
    }

    public static function getLogger(): Monolog
    {
        return self::$logger ?? throw new ConfigurationException('Extension Logger is not enabled');
    }

    private function open(string $name): RotatingFileHandler
    {
        $file = new RotatingFileHandler("$this->directory$name.log", $this->config['max_files']);
        $file->setFormatter(new LineFormatter(ignoreEmptyContextAndExtra: true));
        return $file;
    }

    public function beforeSuite(SuiteEvent $event): void
    {
        $name = $event->getSuite()->getName();
        $this->core->info("Suite $name started");
        $this->suite = strtr($name, '\\/', '__');
    }

    public function afterSuite(SuiteEvent $event): void
    {
        self::$logger = $this->core;
        $this->core->info("Suite {$event->getSuite()->getName()} finished");
        $this->file?->close();
        $this->file = null;
    }

    public function beforeTest(TestEvent $event): void
    {
        self::$logger = new Monolog(Descriptor::getTestFullName($event->getTest()), [$this->file ??= $this->open($this->suite)]);
        self::$logger->info('------------------------------------');
        self::$logger->info('STARTED: ' . mb_ucfirst(Descriptor::getTestAsString($event->getTest())));
    }

    public function testSuccess(TestEvent $event): void
    {
        self::getLogger()->info('PASSED');
    }

    public function testFail(FailEvent $event): void
    {
        self::getLogger()->alert($event->getFail()->getMessage());
        self::getLogger()->info('# FAILED #');
    }

    public function testError(FailEvent $event): void
    {
        self::getLogger()->alert($event->getFail()->getMessage());
        self::getLogger()->info('# ERROR #');
    }

    public function testSkipped(FailEvent $event): void
    {
        self::getLogger()->info("# Skipped # {$event->getFail()->getMessage()}");
    }

    public function testIncomplete(FailEvent $event): void
    {
        self::getLogger()->info("# Incomplete # {$event->getFail()->getMessage()}");
    }

    public function testUseless(FailEvent $event): void
    {
        self::getLogger()->info("# Useless # {$event->getFail()->getMessage()}");
    }

    public function beforeStep(StepEvent $event): void
    {
        self::getLogger()->info($event->getStep()->getSentence());
    }

    public function finish(PrintResultEvent $event): void
    {
        $result = $event->getResult();
        $this->core->info("Finished: {$result->count()} tests, " . count($result->failedTests()) . ' failed');
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Behat\Gherkin\Node\StepNode;
use Behat\Gherkin\Node\TableNode;
use Codeception\Configuration;
use Codeception\Event\TestEvent;
use Codeception\Events;
use Codeception\Exception\ConfigurationException;
use Codeception\Internal\Report\ConsoleReport;
use Codeception\Lib\Console\Output;
use Codeception\SuiteManager;
use Codeception\Test\Cest;
use Codeception\Test\Gherkin;
use Codeception\Test\Interfaces\ScenarioDriven;
use Codeception\Test\Loader;
use Codeception\Test\Test;
use Codeception\TestInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

final readonly class Inspector
{
    private EventDispatcher $dispatcher;

    private Output $output;

    private array $settings;

    private ?string $path;

    public function __construct(InputInterface $input, OutputInterface $output)
    {
        $this->output = $output instanceof Output ? $output : new Output();
        $this->dispatcher = new EventDispatcher();
        PhpUnit::prepare();
        $config = Configuration::config($input->getOption('config'), Options::overrides($input->getOption('override')));
        [$suite, $path] = [$input->getArgument('suite'), $input->hasArgument('test') ? $input->getArgument('test') : null];
        if ($path === null && !in_array(strtolower($suite), array_map(strtolower(...), Configuration::suites()), true)) {
            [$suite, $path] = self::locate($suite, $config);
        }
        Runner::limitMemory($config['settings']['memory_limit']);
        $this->settings = Configuration::suiteSettings(Runner::suiteNamed($suite), $config);
        $this->path = $path;
    }

    private static function locate(string $path, array $config): array
    {
        $given = array_find([$path, strtr($path, '\\', '/')], static fn(string $file) => file_exists($file));
        return $given === null ? [$path, ''] : [Runner::suiteOf($given, $config) ?? $path, (string) realpath($given)];
    }

    public function dryRun(): void
    {
        $report = new ConsoleReport($this->output, new Options(steps: true));
        $this->dispatcher->addListener(Events::STEP_BEFORE, $report->printStep(...));
        $tests = $this->loadScenarios();
        $tests || $this->output->line("Suite {$this->settings['name']} has no scenarios to show");
        foreach ($tests as $test) {
            $this->output->writeln('');
            $report->printTestStart(new TestEvent($test));
            $problem = self::play($test);
            $metadata = $test->getMetadata();
            $reason = $metadata->getSkip() ?? $metadata->getIncomplete();
            if ($reason !== null) {
                $this->output->line("\n " . ($metadata->getSkip() !== null ? 'SKIPPED' : 'INCOMPLETE'), 'pending');
                $this->output->line($reason);
            } elseif ($problem) {
                $this->output->line("\n The rest depends on real results: {$problem->getMessage()}", 'pending');
            }
        }
    }

    public function snippets(): void
    {
        $snippets = [];
        foreach ($this->loadScenarios() as $test) {
            foreach ($test instanceof Gherkin ? $test->undefinedSteps() : [] as $step) {
                [$pattern, $parameters] = self::patternOf($step);
                $snippets[$pattern] ??= [$step->getKeywordType(), $parameters];
            }
        }
        if (!$snippets) {
            $this->output->line('All steps are defined');
            return;
        }
        $this->output->line('Add these methods to ' . ActorGenerator::actorClass($this->settings) . ", or to any other context:\n");
        $reaction = PhpUnit::isInstalled() ? '\PHPUnit\Framework\Assert::markTestIncomplete' : 'throw new \Codeception\Exception\Incomplete';
        $names = [];
        foreach ($snippets as $pattern => [$type, $parameters]) {
            $name = self::methodName($pattern);
            $names[$name] = ($names[$name] ?? 0) + 1;
            $name .= $names[$name] > 1 ? $names[$name] : '';
            $signature = implode(', ', $parameters);
            $literal = var_export($pattern, true);
            $message = var_export("Step `$pattern` is not defined", true);
            $this->output->line(<<<PHP
                    #[\\Codeception\\Attribute\\$type($literal)]
                    public function $name($signature)
                    {
                        $reaction($message);
                    }

                PHP);
        }
    }

    public function steps(): void
    {
        $this->createSuite();
        $contexts = new Loader\Gherkin($this->settings)->getSteps();
        foreach ($contexts as $context => $steps) {
            $width = max([0, ...array_map(static fn(array $step) => mb_strlen($step[2]), $steps)]);
            $this->output->line("Steps from $context context:\n", 'bold');
            foreach ($steps as [$class, $method, $pattern]) {
                $this->output->line('  ' . mb_str_pad($pattern, $width) . "  $class::$method");
            }
            $steps || $this->output->line('  No steps are defined');
            $this->output->writeln('');
        }
    }

    private function createSuite(): SuiteManager
    {
        $manager = new SuiteManager($this->dispatcher, $this->settings['name'], $this->settings);
        $manager->createModules();
        $this->settings['actor'] && new ActorGenerator($this->settings, $manager->getModuleContainer())->build();
        return $manager;
    }

    /** @return Test[] */
    private function loadScenarios(): array
    {
        $manager = $this->createSuite();
        $path = (string) $this->path;
        $isFound = $path === '' || file_exists($path) || file_exists($this->settings['path'] . $path) || !str_ends_with($path, '.feature');
        $manager->loadTests($isFound ? $this->path : null);
        $tests = array_filter($manager->getSuite()->getTests(), static fn(TestInterface $test) => $test instanceof Test && $test instanceof ScenarioDriven && ($isFound || str_ends_with($test->getMetadata()->getFilename(), "/$path")));
        $isFound || $tests || throw new ConfigurationException("File or path not found: $path");
        $modules = new DryModules($manager->getModuleContainer());
        foreach ($tests as $test) {
            $test->getMetadata()->setServices(['di' => clone $manager->di, 'dispatcher' => $this->dispatcher, 'modules' => $modules]);
        }
        return $tests;
    }

    private static function play(Test $test): ?\Throwable
    {
        try {
            $test instanceof Cest && $test->getMetadata()->getDi()->injectDependencies($test->getTestInstance());
            $test->test();
            return null;
        } catch (\Throwable $problem) {
            return $problem;
        }
    }

    /** @return array{string, list<string>} */
    private static function patternOf(StepNode $step): array
    {
        $parameters = [];
        $counts = ['arg' => 0, 'num' => 0];
        $text = Gherkin::textOf($step);
        $pattern = preg_replace_callback('~"[^"]*"|(?<!\w)(?:-(?=\d)|\p{Sc})?\d++(?:[.,]\d++)*+\p{Sc}?(?!\w)~u', static function (array $match) use (&$parameters, &$counts): string {
            $kind = $match[0][0] === '"' ? 'arg' : 'num';
            $name = $kind . ++$counts[$kind];
            $parameters[] = "\$$name";
            return ":$name";
        }, $text) ?? $text;
        foreach ($step->getArguments() as $argument) {
            $argument instanceof TableNode && $parameters[] = '\Behat\Gherkin\Node\TableNode $table';
        }
        return [$pattern, $parameters];
    }

    private static function methodName(string $pattern): string
    {
        preg_match_all('~[a-z\d_]+~i', preg_replace('~:\w+|\'~', '', $pattern) ?? $pattern, $words);
        $name = lcfirst(implode('', array_map(ucfirst(...), $words[0])));
        return match (true) {
            $name === '' => 'step_' . substr(sha1($pattern), 0, 9),
            ctype_digit($name[0]) => "step$name",
            default => $name,
        };
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Configuration;
use Codeception\Exception\ConfigurationException;
use Codeception\Internal\Command;
use Codeception\Internal\Runner;
use Codeception\Test\Descriptor;
use Codeception\Test\Interfaces\ScenarioDriven;
use Codeception\Test\Loader;
use Codeception\TestInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Generates user-friendly text scenarios from scenario-driven tests (Cest).
 *
 * * `codecept g:scenarios Acceptance` - for all acceptance tests
 * * `codecept g:scenarios Acceptance --format html` - in html format
 * * `codecept g:scenarios Acceptance --path doc` - generate scenarios to `doc` dir
 */
class GenerateScenarios extends Command
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED];

    protected const array OPTIONS = self::OVERRIDE + [
        'path' => ['p', self::VALUE, 'Directory to write to'],
        'single-file' => ['', self::FLAG, 'Write all scenarios to the same file'],
        'format' => ['f', self::VALUE, 'Format: html or text (default)'],
    ];

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->loadConfig($input);
        $suite = $input->getArgument('suite');
        $settings = $this->getSuiteConfig($suite);
        $suite = Runner::findSuite($suite) ?? $suite;
        [$extension, $header, $footer] = match ($format = $input->getOption('format') ?? 'text') {
            'text' => ['txt', '', ''],
            'html' => ['html', '<html><body>', '</body></html>'],
            default => throw new ConfigurationException("Unknown format: $format, use text or html"),
        };
        $path = rtrim($input->getOption('path') ?? Configuration::dataDir() . 'scenarios', '/\\');
        $bootstrap = (string) ($settings['bootstrap'] ?? '');
        $file = codecept_is_path_absolute($bootstrap) ? $bootstrap : $settings['path'] . $bootstrap;
        is_file($file) && (static fn() => require_once $file)();
        $loader = new Loader($settings);
        $loader->loadTests();
        $all = '';
        foreach ($loader->getTests() as $test) {
            if (!$test instanceof ScenarioDriven || !method_exists($test, 'getScenarioText')) {
                continue;
            }
            $text = $test->getScenarioText($format);
            $name = self::nameOf($test);
            if ($input->getOption('single-file')) {
                $all .= $text;
                $output->writeln("* $name rendered");
                continue;
            }
            $this->save("$path/$suite/$name.$extension", $header . $text . $footer);
            $output->writeln("* $name generated");
        }
        $input->getOption('single-file') && $this->save("$path/$suite.$extension", $header . $all . $footer);
        return self::SUCCESS;
    }

    private function save(string $file, string $content): void
    {
        @$this->createFile($file, $content, true) || throw new ConfigurationException("$file can't be written");
    }

    private static function nameOf(TestInterface $test): string
    {
        $signature = Descriptor::getTestSignature($test);
        $name = preg_replace(['~^.*\\\\(?=\w+(?:$|:))~', '~(?:Cept|Cest)(?=:|$)~', '~(?<=[a-z\d])(?=[A-Z])~'], ['', '', '_'], $signature) ?? $signature;
        return trim(preg_replace('~[^\w.-]+~u', '.', $name) ?? $name, '.');
    }
}

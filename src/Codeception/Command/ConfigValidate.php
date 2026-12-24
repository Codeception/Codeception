<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Configuration;
use Codeception\Exception\ConfigurationException;
use Codeception\Internal\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Validates and prints Codeception config.
 * Use it to debug Yaml configs
 *
 * Check config:
 *
 * * `codecept config:validate`: check global config
 * * `codecept config:validate Unit`: check suite config
 *
 * Load config:
 *
 * * `codecept config:validate -c path/to/another/config`: from another dir
 * * `codecept config:validate -c another_config.yml`: from another config file
 *
 * Check overriding config values (like in `run` command)
 *
 * * `codecept config:validate -o "settings: shuffle: true"`: enable shuffle
 * * `codecept config:validate -o "settings: lint: false"`: disable linting
 * * `codecept config:validate Functional -o "modules: config: Db: dsn: 'mysql:host=localhost;dbname=test'"`: change module config of suite
 *
 */
class ConfigValidate extends Command
{
    protected const array ARGUMENTS = ['suite' => self::OPTIONAL];

    protected const array OPTIONS = ['override' => ['o', self::VALUES, 'Override config values']];

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $config = $this->loadConfig($input);
            $suite = $input->getArgument('suite');
            $suites = $suite === null ? $this->getSuites() : [$suite];
            $settings = array_map($this->getSuiteConfig(...), $suites);
            $output->writeln($this->format($suite === null ? $config : $settings[0]));
        } catch (ConfigurationException $e) {
            $output->writeln("<error>{$e->getMessage()}</error>");
            return self::FAILURE;
        }
        $output->writeln("\nRoot:   " . codecept_root_dir() . "\nOutput: " . codecept_output_dir() . "\nData:   " . codecept_data_dir());
        $output->writeln("\n<info>Configuration is valid</info>, suites: " . implode(', ', array_column($settings, 'name')));
        if (!$suites && !Configuration::includes()) {
            $output->writeln('<comment>Warning: no suites found</comment>, create one with: codecept generate:suite Unit');
        }
        return self::SUCCESS;
    }

    private function format(array $config, string $indent = ''): string
    {
        $lines = [];
        foreach ($config as $key => $value) {
            $lines[] = $indent . match (true) {
                $value === [] => "$key: []",
                is_array($value) => "$key:\n" . $this->format($value, "$indent  "),
                is_string($value) => "$key => $value",
                default => "$key => " . var_export($value, true),
            };
        }
        return implode("\n", $lines);
    }
}

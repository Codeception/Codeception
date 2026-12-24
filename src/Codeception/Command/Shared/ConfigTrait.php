<?php

declare(strict_types=1);

namespace Codeception\Command\Shared;

use Codeception\Configuration;
use Codeception\Internal\Options;
use Codeception\Internal\Runner;
use Symfony\Component\Console\Input\InputInterface;

trait ConfigTrait
{
    protected function loadConfig(InputInterface $input): array
    {
        $path = $input->hasArgument('path') ? $input->getArgument('path') : null;
        return Configuration::config($path ?? $input->getOption('config'), Options::overrides($input->hasOption('override') ? $input->getOption('override') : []));
    }

    protected function getGlobalConfig(?string $file = null): array
    {
        return Configuration::config($file);
    }

    /** @param string[] $values */
    protected function overrideConfig(array $values): array
    {
        return Configuration::override(Options::overrides($values));
    }

    /** @param string[] $extensions */
    protected function enableExtensions(array $extensions): array
    {
        return Configuration::append(['extensions' => ['enabled' => $extensions]]);
    }

    protected function getSuiteConfig(string $suite): array
    {
        return Configuration::suiteSettings(Runner::matchSuites([$suite])[0], $this->getGlobalConfig());
    }

    /** @return string[] */
    protected function getSuites(): array
    {
        return Configuration::suites();
    }
}

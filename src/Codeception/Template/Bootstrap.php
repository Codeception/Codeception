<?php

declare(strict_types=1);

namespace Codeception\Template;

use Codeception\Configuration;
use Codeception\Extension\RunFailed;
use Codeception\InitTemplate;
use Symfony\Component\Yaml\Yaml;

class Bootstrap extends InitTemplate
{
    protected string $supportDir = 'tests/Support';

    protected string $dataDir = 'tests/Support/Data';

    protected string $envsDir = 'tests/_envs';

    protected string $outputDir = 'tests/_output';

    public function setup()
    {
        $this->checkInstalled();
        if ($this->input->hasOption('actor') && $this->input->getOption('actor')) {
            $this->actorSuffix = $this->input->getOption('actor');
        }
        $this->createGlobalConfig();
        $this->createDirs();
        if ($this->input->hasOption('empty') && $this->input->getOption('empty')) {
            return;
        }
        $this->addModulesToComposer(['PhpBrowser', 'Asserts']);
        $this->createUnitSuite();
        $this->createFunctionalSuite();
        $this->createAcceptanceSuite();
        $this->saySuccess('Codeception is set up for acceptance, functional and unit tests');
        $options = $this->workDir === '.' ? '' : " -c $this->workDir";
        $this->say("\nCreate the first test:\n\n  codecept generate:cest Acceptance First$options");
    }

    public function createGlobalConfig(): void
    {
        $this->createFile('codeception.yml', Yaml::dump(array_filter([
            'namespace' => $this->namespace,
            'support_namespace' => $this->supportNamespace,
            'paths' => ['tests' => 'tests', 'output' => $this->outputDir, 'data' => $this->dataDir, 'support' => $this->supportDir, 'envs' => $this->envsDir],
            'actor_suffix' => $this->actorSuffix,
            'extensions' => ['enabled' => [RunFailed::class]],
        ]), 4));
        $this->sayInfo('Created codeception.yml');
        Configuration::config('codeception.yml');
    }

    protected function createDirs(): void
    {
        $this->createEmptyDirectory($this->dataDir);
        $this->gitIgnore($this->outputDir);
        $this->gitIgnore("$this->supportDir/_generated");
        $this->createDirectoryFor("$this->supportDir/Helper");
    }

    protected function createUnitSuite(string $actor = 'Unit'): void
    {
        $this->createSuite('Unit', $actor, <<<YAML
            # Classes on their own, or along with others
            actor: $actor$this->actorSuffix
            modules:
                enabled:
                    - Asserts

            YAML);
    }

    protected function createFunctionalSuite(string $actor = 'Functional'): void
    {
        $this->createSuite('Functional', $actor, <<<YAML
            # The application is executed by its framework, without a web server.
            # Remove this suite if you don't use a framework.
            actor: $actor$this->actorSuffix
            modules:
                enabled:
                    # add the module of the framework here, such as Symfony, Laravel or Yii2

            YAML);
    }

    protected function createAcceptanceSuite(string $actor = 'Acceptance'): void
    {
        $this->createSuite('Acceptance', $actor, <<<YAML
            # Uses the application the way a visitor does. PHP requests the pages; use WebDriver for a real browser.
            actor: $actor$this->actorSuffix
            modules:
                enabled:
                    - PhpBrowser:
                        url: http://localhost/myapp
            step_decorators:
                - Codeception\\Step\\ConditionalAssertion
                - Codeception\\Step\\TryTo
                - Codeception\\Step\\Retry

            YAML);
    }

    protected function createSuite(string $name, string $actor, string $config): void
    {
        $this->createFile("tests/$name.suite.yml", $config);
        $this->createEmptyDirectory("tests/$name");
        $this->sayInfo("Created tests/$name.suite.yml");
        $this->createActor("$actor$this->actorSuffix", $this->supportDir, Configuration::suiteSettings($name, Configuration::config()));
    }
}

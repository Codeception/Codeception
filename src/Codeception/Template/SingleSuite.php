<?php

declare(strict_types=1);

namespace Codeception\Template;

use Codeception\Configuration;
use Codeception\InitTemplate;

abstract class SingleSuite extends InitTemplate
{
    protected function createSuite(string $directory, string $suite, string $settings, string $project = '', bool $hasActor = true, ?string $name = null, string $test = ''): void
    {
        $actor = "$suite$this->actorSuffix";
        $settings = ($hasActor ? "actor: $actor\n" : '') . "path: .\n$settings";
        $this->createFile('codeception.yml', "namespace: $this->namespace\nsupport_namespace: $this->supportNamespace\nsuites:\n    $suite:\n"
            . preg_replace('~^(?=.)~m', '        ', $settings) . <<<YAML
                paths:
                    tests: $directory
                    output: $directory/_output
                    data: $directory/Support/Data
                    support: $directory/Support
                    envs: $directory/_envs
                $project
                YAML);
        $this->sayInfo('Created codeception.yml');
        Configuration::config('codeception.yml');
        $this->createEmptyDirectory("$directory/Support/Data");
        $this->gitIgnore("$directory/_output");
        $this->gitIgnore("$directory/Support/_generated");
        $hasActor && $this->createActor($actor, "$directory/Support", Configuration::suiteSettings($suite, Configuration::config()));
        if ($name) {
            $namespace = trim($this->namespace, '\\');
            $this->createFile("$directory/{$name}Cest.php", "<?php\n\ndeclare(strict_types=1);\n" . ($namespace === '' ? '' : "\nnamespace $namespace;\n")
                . "\nuse " . trim("$namespace\\$this->supportNamespace\\$actor", '\\') . ";\n\nfinal class {$name}Cest\n{\n$test\n}\n");
            $this->sayInfo("Created $directory/{$name}Cest.php");
        }
    }

    protected function askForDirectory(): string
    {
        $this->checkInstalled();
        return rtrim($this->ask('Where will the tests be stored?', 'tests'), '/\\');
    }

    protected function finish(string ...$steps): void
    {
        $this->say();
        $this->saySuccess('INSTALLATION COMPLETE');
        $this->say("\n<bold>Next steps:</bold>");
        $number = 0;
        foreach ([...$steps, 'Run the tests: <comment>codecept run' . ($this->workDir === '.' ? '' : " -c $this->workDir") . '</comment>'] as $step) {
            $this->say(++$number . ". $step");
        }
    }
}

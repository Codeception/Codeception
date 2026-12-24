<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Application;
use Codeception\Configuration;
use Codeception\Exception\ConfigurationException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

abstract class Generator extends Command
{
    protected const array OPTIONS = ['override' => ['o', self::VALUES, 'Override config values']];

    protected OutputInterface $output;

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->loadConfig($input);
        chdir(Configuration::projectDir());
        $this->output = $output;
        try {
            $this->generate(...array_slice(array_values($input->getArguments()), -count(static::ARGUMENTS)));
            return self::SUCCESS;
        } catch (ConfigurationException $e) {
            $output->writeln('<error>' . OutputFormatter::escape($e->getMessage()) . '</error>');
            return self::FAILURE;
        }
    }

    protected function write(string $file, string $content, string $what): void
    {
        $path = self::shown($file);
        if (!@$this->createFile($file, $content)) {
            $isWritable = is_file($file) || is_writable(dirname($file)) || !is_dir(dirname($file));
            throw new ConfigurationException("File $path " . ($isWritable ? 'already exists' : "can't be written"));
        }
        $this->output->writeln("<info>$what was created in $path</info>");
    }

    protected static function shown(string $file): string
    {
        return str_replace((Application::$directory ?: getcwd()) . DIRECTORY_SEPARATOR, '', $file);
    }

    /** @return array{string, string, string} */
    protected function target(string $directory, string $namespace, string $name, string $suffix = ''): array
    {
        foreach ($this->breakParts($name) as $part) {
            preg_match('~^[a-z_\x80-\xff][\w\x80-\xff]*$~i', $part) || throw new ConfigurationException("'$name' is not a valid name for a class");
        }
        $file = $this->completeSuffix($this->getShortClassName($name), $suffix);
        return [
            $this->createDirectoryFor($directory, $name) . $file,
            $this->getNamespaceHeader(trim($namespace, '\\') . '\\' . implode('\\', $this->breakParts($name))),
            basename($file, '.php'),
        ];
    }

    protected function supportTarget(string $type, string $name, ?string $suite = null): array
    {
        $path = $suite === null ? $type : "$type/" . ucfirst($suite);
        $config = $suite === null ? $this->getGlobalConfig() : $this->getSuiteConfig($suite);
        return $this->target(Configuration::supportDir() . $path, ActorGenerator::supportNamespace($config) . '\\' . strtr($path, '/', '\\'), $name);
    }

    protected function actorConstructor(?string $suite): string
    {
        $actor = $suite === null ? null : ActorGenerator::actorClass($this->getSuiteConfig($suite));
        if ($actor === null) {
            return '';
        }
        $property = lcfirst($this->getShortClassName($actor));
        return "\n    /** @var \\$actor */\n    protected \$$property;\n\n    public function __construct(\\$actor \$I)\n    {\n        \$this->$property = \$I;\n    }\n";
    }

    protected static function testNamespace(array $config): string
    {
        return ($config['namespace'] ?? '') . '\\' . ucfirst($config['name']);
    }
}

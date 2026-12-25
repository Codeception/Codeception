<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Application;
use Codeception\Command\Shared\ConfigTrait;
use Codeception\Command\Shared\FileSystemTrait;
use Codeception\Configuration;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

abstract class Command extends \Symfony\Component\Console\Command\Command
{
    use ConfigTrait;
    use FileSystemTrait;

    protected const bool REQUIRED = true;
    protected const bool OPTIONAL = false;
    protected const OptionMode FLAG = OptionMode::Flag;
    protected const OptionMode VALUE = OptionMode::Value;
    protected const OptionMode OPTIONAL_VALUE = OptionMode::OptionalValue;
    protected const OptionMode VALUES = OptionMode::Values;

    protected const array OVERRIDE = ['override' => ['o', self::VALUES, 'Override config values']];

    private const array DESCRIPTIONS = [
        'suite' => 'Name of a suite',
        'test' => 'File of the suite, or directory',
        'path' => 'Directory of the project, the current one by default',
        'class' => 'Name of the class, may have a namespace',
        'feature' => 'Name of the feature',
        'env' => 'Name of the environment',
        'group' => 'Name of the group',
        'name' => 'Name of the class',
        'page' => 'Name of the class, if a suite is given',
        'snapshot' => 'Name of the class, if a suite is given',
        'step' => 'Name of the class',
        'actor' => 'Name of the actor, made from the one of the suite by default',
        'template' => 'Name of the template, or class',
    ];

    /** @var array<string, bool> */
    protected const array ARGUMENTS = [];

    /** @var array<string, array{string, OptionMode, string}> */
    protected const array OPTIONS = [];

    protected const ?string DESCRIPTION = null;

    protected function configure(): void
    {
        $suites = $this->getName() === 'generate:suite' ? [] : static fn() => Configuration::exists() ? array_values(Configuration::suites()) : [];
        foreach (static::ARGUMENTS as $name => $isRequired) {
            $this->addArgument($name, $isRequired ? InputArgument::REQUIRED : InputArgument::OPTIONAL, self::DESCRIPTIONS[$name] ?? '', null, $name === 'suite' ? $suites : []);
        }
        foreach (static::OPTIONS as $name => [$short, $mode, $description]) {
            // [] isn't printed as default
            $this->addOption($name, $short, $mode->value, $description, $mode === self::OPTIONAL_VALUE ? [] : null);
        }
        $comment = (string) new \ReflectionClass(static::class)->getDocComment();
        $text = trim(preg_replace(['~^/\*\*|\*/$~', '~^\h*\* ?~m'], '', $comment) ?? $comment);
        parent::getDescription() === '' && $this->setDescription(static::DESCRIPTION ?? rtrim((string) strtok($text, "\n"), ':'));
        parent::getHelp() === '' && $this->setHelp(preg_replace(['~\nFull reference:.*~s', '~```(?:yaml)?\n?|`~'], '', $text) ?? $text);
    }

    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        $absolute = static fn(?string $path) => $path !== null && Application::$directory !== '' && !codecept_is_path_absolute($path) && file_exists(Application::$directory . "/$path")
            ? Application::$directory . "/$path"
            : $path;
        $input->hasOption('config') && $input->setOption('config', $absolute($input->getOption('config')));
        $input->hasArgument('path') && $input->setArgument('path', $absolute($input->getArgument('path')));
    }
}

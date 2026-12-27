<?php

declare(strict_types=1);

namespace Codeception\Test\Loader;

use Behat\Gherkin\Dialect\CucumberDialectProvider;
use Behat\Gherkin\GherkinCompatibilityMode;
use Behat\Gherkin\Lexer;
use Behat\Gherkin\Node\ExampleNode;
use Behat\Gherkin\Node\FeatureNode;
use Behat\Gherkin\Node\OutlineNode;
use Behat\Gherkin\Node\ScenarioInterface;
use Behat\Gherkin\Node\ScenarioNode;
use Behat\Gherkin\Parser;
use Codeception\Configuration;
use Codeception\Exception\ConfigurationException;
use Codeception\Exception\ParseException;
use Codeception\Exception\TestParseException;
use Codeception\Internal\ActorGenerator;
use Codeception\Internal\Attributes;
use Codeception\Internal\Files;
use Codeception\Test\Gherkin as GherkinTest;

class Gherkin implements LoaderInterface
{
    private array $tests = [];

    private ?Parser $parser = null;

    private readonly array $contexts;

    /** @var array<string, array<string, array{class-string, string, string}>> */
    private array $definitions = [];

    public function __construct(array $settings = [])
    {
        $contexts = $settings['gherkin']['contexts'] ?? [];
        $contexts['default'] = (array) ($contexts['default'] ?? []) ?: array_filter([ActorGenerator::actorClass($settings)]);
        if (isset($contexts['path'])) {
            $directory = rtrim(codecept_absolute_path($contexts['path']), '/\\');
            foreach (self::phpFilesIn($directory) as $file) {
                $class = trim(($contexts['namespace_prefix'] ?? '') . '\\' . strtr(substr($file, strlen($directory) + 1, -4), '/', '\\'), '\\');
                if (class_exists($class) && new \ReflectionClass($class)->isInstantiable()) {
                    $contexts['default'][] = $class;
                }
            }
        }
        $this->contexts = $contexts;
    }

    /** Level by level, as the last context wins. */
    private static function phpFilesIn(string $directory): array
    {
        $files = [];
        for ($directories = [$directory]; $directories; $directories = array_filter($paths, static fn(string $path) => is_dir($path) && is_readable($path) && !Files::isLoop($path))) {
            $paths = array_merge(...array_map(static fn(string $directory) => Files::matching("$directory/", '*'), $directories));
            array_push($files, ...array_filter($paths, static fn(string $path) => str_ends_with($path, '.php')));
        }
        return $files;
    }

    public static function isAvailable(): bool
    {
        return class_exists(Parser::class);
    }

    public static function howToInstall(string $file): string
    {
        return "$file needs behat/gherkin, which Codeception 6 no longer installs. Run:
  composer require --dev behat/gherkin";
    }

    public function getPattern(): string
    {
        return '~\.feature$~';
    }

    public function loadTests(string $filename): void
    {
        self::isAvailable() || throw new ConfigurationException(self::howToInstall(codecept_relative_path($filename)));
        $this->parser ??= new Parser(new Lexer(new CucumberDialectProvider()), GherkinCompatibilityMode::GHERKIN_42);
        try {
            $feature = $this->parser->parse(Files::read($filename), $filename);
        } catch (\Behat\Gherkin\Exception\Exception $e) {
            throw new TestParseException($filename, $e->getMessage());
        }
        foreach ($feature?->getScenarios() ?? [] as $scenario) {
            $steps = [];
            $isOutline = $scenario instanceof OutlineNode;
            foreach ($isOutline ? array_values($scenario->getExamples()) : [$scenario] as $index => $example) {
                $steps[implode(' ', $example->getTags())] ??= $this->stepsFor($feature, $example);
                $title = $scenario->getTitle() . ($example instanceof ExampleNode ? ' | ' . str_replace("\n", '\n', implode(', ', $example->getTokens())) : '');
                $node = $example instanceof ScenarioNode ? $example : new ScenarioNode($title, $example->getTags(), $example->getSteps(), $example->getKeyword(), $example->getLine(), $isOutline ? $scenario->getDescription() : null);
                $test = new GherkinTest($feature, $node, $steps[implode(' ', $example->getTags())], $isOutline ? $index : null);
                $test->preload();
                $this->tests[] = $test;
            }
        }
    }

    public function getTests(): array
    {
        return $this->tests;
    }

    /** @return array<string, array<string, array{class-string, string, string}>> */
    public function getSteps(): array
    {
        $steps = ['default' => $this->definitionsOf($this->contexts['default'])];
        foreach (['tag', 'role'] as $kind) {
            foreach ($this->contexts[$kind] ?? [] as $name => $classes) {
                $steps["$kind:$name"] = $this->definitionsOf((array) $classes);
            }
        }
        return $steps;
    }

    private function stepsFor(FeatureNode $feature, ScenarioInterface $scenario): array
    {
        $steps = [];
        foreach ([...$scenario->getTags(), ...$feature->getTags()] as $tag) {
            $steps += $this->definitionsOf((array) ($this->contexts['tag'][ltrim($tag, '@')] ?? []));
        }
        foreach ($this->contexts['role'] ?? [] as $role => $classes) {
            $pattern = strtr(preg_quote($role, '~'), ['\*' => '.*', '\?' => '.']);
            if (preg_match("~\bas an? $pattern\h*$~imu", (string) $feature->getDescription())) {
                $steps += $this->definitionsOf((array) $classes);
                break;
            }
        }
        return $steps + $this->definitionsOf($this->contexts['default']);
    }

    /** @param string[] $contexts */
    private function definitionsOf(array $contexts): array
    {
        $steps = [];
        foreach ($contexts as $context) {
            $steps = ($this->definitions[$context] ??= $this->readContext($context)) + $steps;
        }
        return $steps;
    }

    private function readContext(string $context): array
    {
        $class = array_find([$context, Configuration::supportNamespace() . "\\$context"], static fn(string $class) => class_exists($class))
            ?? throw new ConfigurationException("Gherkin context $context does not exist");
        $steps = [];
        foreach (new \ReflectionClass($class)->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            foreach (array_merge(...array_values(array_intersect_key(Attributes::ofMethod($method->getDeclaringClass(), $method->name), ['given' => 1, 'when' => 1, 'then' => 1]))) as $pattern) {
                $regex = $this->makePlaceholderPattern($pattern);
                @preg_match($regex, '') === false && throw new ParseException("Pattern `$pattern` of $class::$method->name is not a valid regular expression");
                $steps[$regex] = [$class, $method->name, $pattern];
            }
        }
        return $steps;
    }

    public function makePlaceholderPattern(string $pattern): string
    {
        if (preg_match('~^/.*/[a-zA-Z]*$~s', $pattern)) {
            return $pattern;
        }
        $regex = preg_quote($pattern, '#');
        $regex = preg_replace('~"?\\\\?:\w+"?~', '(?|"((?:[^"\\\\\\\\]|\\\\\\\\.)*)"|[^\d\s"+-]?([-+]?[.,]?\d[\d.,]*)[^\d\s"]?)', $regex) ?? $regex;
        $regex = preg_replace('~\\\\\((\w{1,2})\\\\\)~u', '(?:$1|\\\\($1\\\\))?', $regex) ?? $regex;
        $regex = preg_replace_callback('~(?<![\w:/?])\w+(?:/\w+)+(?![\w/])~u', static fn(array $match) => '(?:' . strtr($match[0], '/', '|') . ')', $regex) ?? $regex;
        return "#^$regex$#u";
    }
}

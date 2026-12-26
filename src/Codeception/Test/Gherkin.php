<?php

declare(strict_types=1);

namespace Codeception\Test;

use Behat\Gherkin\Node\ArgumentInterface;
use Behat\Gherkin\Node\FeatureNode;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\ScenarioNode;
use Behat\Gherkin\Node\StepNode;
use Behat\Gherkin\Node\TableNode;
use Codeception\Scenario;
use Codeception\Step\Comment;
use Codeception\Step\Meta;
use Codeception\Util\ReflectionHelper;

class Gherkin extends ScenarioTest
{
    /** @param array<string, array{0: class-string, 1: string, 2?: string}> $steps */
    public function __construct(
        private readonly FeatureNode $featureNode,
        private readonly ScenarioNode $scenarioNode,
        private readonly array $steps = [],
        ?int $index = null,
    ) {
        $metadata = $this->getMetadata();
        $metadata->setName((string) $scenarioNode->getName());
        $metadata->setFeature((string) $featureNode->getTitle());
        $metadata->setFilename((string) $featureNode->getFile());
        $index === null || $metadata->setIndex($index);
        $metadata->setParams(['group' => array_values(array_unique(array_map(static fn(string $tag) => ltrim($tag, '@'), [...$featureNode->getTags(), ...$scenarioNode->getTags()])))]);
    }

    public function preload(): void
    {
        $problems = [];
        $hint = '';
        foreach ($this->stepNodes() as $step) {
            $matches = $this->match($step);
            if (!$matches) {
                $problems[] = 'Step definition for `' . self::textOf($step) . '` not found in contexts';
                $hint = "\nRun gherkin:snippets to define missing steps";
            } elseif (count($matches) > 1) {
                $problems[] = "Ambiguous step: `{$step->getText()}` matches multiple definitions:\n"
                    . implode("\n", array_map(static fn(string $regex, array $match) => "- $regex ($match[0]:$match[1])", array_keys($matches), $matches));
            }
        }
        $problems && $this->getMetadata()->setIncomplete(implode("\n", array_unique($problems)) . $hint);
    }

    public function test(): void
    {
        $this->createActor();
        $di = $this->getMetadata()->getDi();
        array_map($this->getScenario()->runStep(...), $this->descriptions());
        foreach ($this->stepNodes() as $step) {
            $this->getScenario()->runStep(self::describe($step));
            foreach ($this->match($step) as [$class, $method, $arguments]) {
                foreach ($step->getArguments() as $argument) {
                    if ($argument instanceof TableNode) {
                        $arguments[] = $argument;
                    }
                }
                ReflectionHelper::invokePrivateMethod($di->instantiate($class), $method, $arguments, $class);
            }
        }
    }

    protected function addStepsTo(Scenario $scenario): void
    {
        $scenario->setFeature($this->toString());
        array_map($scenario->addStep(...), [...$this->descriptions(), ...array_map(self::describe(...), $this->stepNodes())]);
    }

    /** @return Comment[] */
    private function descriptions(): array
    {
        $lines = array_filter(array_map(trim(...), explode("\n", "{$this->featureNode->getDescription()}\n{$this->scenarioNode->getDescription()}")));
        return array_map(static fn(string $line) => new Comment($line), array_values($lines));
    }

    private static function describe(StepNode $step): Meta
    {
        return new Meta($step->getText() . self::argumentsAsText($step), [], rtrim($step->getKeyword()), isSentence: true);
    }

    private static function argumentsAsText(StepNode $step): string
    {
        return implode('', array_map(static fn(ArgumentInterface $argument) => "\n   " . str_replace("\n", "\n   ", match (true) {
            $argument instanceof PyStringNode => "\"\"\"\n$argument\n\"\"\"",
            $argument instanceof \Stringable => (string) $argument,
            default => $argument->getNodeType(),
        }), $step->getArguments()));
    }

    /** @return StepNode[] */
    private function stepNodes(): array
    {
        return [...$this->featureNode->getBackground()?->getSteps() ?? [], ...$this->scenarioNode->getSteps()];
    }

    /** @return StepNode[] */
    public function undefinedSteps(): array
    {
        return array_filter($this->stepNodes(), fn(StepNode $step) => !$this->match($step));
    }

    public static function textOf(StepNode $step): string
    {
        return $step->getText() . str_repeat(' ""', count(array_filter($step->getArguments(), static fn(ArgumentInterface $argument) => $argument instanceof PyStringNode)));
    }

    /** @return array<string, array{class-string, string, list<string|PyStringNode>}> */
    private function match(StepNode $step): array
    {
        static $contexts = [], $known = [], $leadingWords = [];
        $context = array_search($this->steps, $contexts, true);
        if ($context === false) {
            $contexts[] = $this->steps;
            $context = array_key_last($contexts);
        }
        $matches = $known[$context][$text = self::textOf($step)] ??= $this->definitionsOf($text, $leadingWords[$context] ??= array_map(static fn(array $definition) => self::leadingWordsOf($definition[2] ?? ''), $this->steps));
        $strings = array_values(array_filter($step->getArguments(), static fn(ArgumentInterface $argument) => $argument instanceof PyStringNode));
        foreach ($strings ? array_keys($matches) : [] as $regex) {
            array_splice($matches[$regex][2], -count($strings), count($strings), $strings);
        }
        return $matches;
    }

    private static function leadingWordsOf(string $pattern): string
    {
        return preg_match('~^(?:[a-z0-9_]+ )+~i', $pattern, $match) ? $match[0] : '';
    }

    private function definitionsOf(string $text, array $leadingWords): array
    {
        $matches = [];
        foreach ($this->steps as $regex => [$class, $method]) {
            if (str_starts_with($text, $leadingWords[$regex]) && preg_match($regex, $text, $arguments)) {
                $matches[$regex] = [$class, $method, array_slice(array_filter($arguments, is_int(...), ARRAY_FILTER_USE_KEY), 1)];
            }
        }
        return $matches;
    }

    public function getFeature(): string
    {
        return (string) $this->featureNode->getTitle();
    }

    public function getScenarioTitle(): string
    {
        return $this->getMetadata()->getName();
    }

    public function getSignature(): string
    {
        return basename($this->getFileName(), '.feature') . ":{$this->getScenarioTitle()}";
    }

    public function toString(): string
    {
        return "{$this->getFeature()}: {$this->getScenarioTitle()}";
    }

    public function getReportFields(): array
    {
        return ['name' => $this->toString(), 'feature' => $this->getFeature(), 'file' => $this->getFileName()];
    }

    public function getFeatureNode(): FeatureNode
    {
        return $this->featureNode;
    }

    public function getScenarioNode(): ScenarioNode
    {
        return $this->scenarioNode;
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Example;
use Codeception\Exception\ConfigurationException;
use Codeception\Internal\Attributes;
use Codeception\Lib\Parser;
use Codeception\Util\ReflectionHelper;
use PHPUnit\Framework\IncompleteTest;
use PHPUnit\Framework\SkippedTest;

class Cest extends ScenarioTest
{
    /** @var \Throwable[] */
    public private(set) array $hookFailures = [];

    public function __construct(private object $testInstance, private readonly string $testMethod, string $file)
    {
        $metadata = $this->getMetadata();
        $metadata->setName($testMethod);
        $metadata->setFilename($file);
        $metadata->setFeature(self::humanize($testMethod));
        $metadata->setParams(Attributes::ofMethod($testInstance::class, $testMethod));
    }

    public function preload(): void
    {
        new Parser($this->getScenario(), $this->getMetadata())->parseFeature($this->getSourceCode());
    }

    public function test(): void
    {
        $I = $this->createActor();
        $failures = $this->attempt(function () use ($I): void {
            $this->callHook('_before', $I);
            $this->callWithHooks($this->testMethod, $I);
            $this->callHook('_passed', $I);
        });
        if ($failures && !self::isBlocked($failures[0])) {
            $failures = [...$failures, ...$this->attempt(fn() => $this->callHook('_failed', $I))];
        }
        $failures = [...$failures, ...$this->attempt(fn() => $this->callHook('_after', $I))];
        $failure = array_find($failures, static fn(\Throwable $failure) => !self::isBlocked($failure)) ?? $failures[0] ?? null;
        $this->hookFailures = array_values(array_filter($failures, static fn(\Throwable $other) => $other !== $failure && !self::isBlocked($other)));
        $failure && throw $failure;
    }

    /** @return \Throwable[] */
    private function attempt(callable $code): array
    {
        try {
            $code();
            return [];
        } catch (\Throwable $failure) {
            return [$failure];
        }
    }

    private static function isBlocked(\Throwable $failure): bool
    {
        return $failure instanceof SkippedTest || $failure instanceof IncompleteTest;
    }

    private function callHook(string $method, ?object $I): void
    {
        if (method_exists($this->testInstance, $method) && new \ReflectionMethod($this->testInstance, $method)->isPublic()) {
            $this->call($method, $I);
        }
    }

    private function callWithHooks(string $method, ?object $I): void
    {
        $hooks = Attributes::ofMethod($this->testInstance::class, $method);
        foreach ($hooks['before'] ?? [] as $hook) {
            $this->callWithHooks($hook, $I);
        }
        $this->call($method, $I);
        foreach ($hooks['after'] ?? [] as $hook) {
            $this->callWithHooks($hook, $I);
        }
    }

    public function prepare(): void
    {
        $this->createActor();
        $this->getMetadata()->getService('di')->injectDependencies($this->testInstance);
        foreach ($this->getMetadata()->getParam('prepare') ?? [] as $method) {
            $this->call($method, null);
        }
    }

    private function call(string $method, ?object $I): void
    {
        $reflection = new \ReflectionMethod($this->testInstance, $method);
        $di = $this->getMetadata()->getService('di');
        $data = $this->getMetadata()->getCurrent('example');
        $example = $data ? new Example($data) : null;
        $example && $di->set($example);
        $defaults = [];
        foreach ($reflection->getParameters() as $i => $parameter) {
            $type = $parameter->getType();
            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                if (is_a($type->getName(), \Codeception\Actor::class, true)) {
                    $I || throw new ConfigurationException("$method() of {$this->getSignature()} needs an actor, but the configuration of its suite has none. Set `actor:` there");
                    $defaults[$i] = $I instanceof ($type->getName()) ? $I : $this->createActor($type->getName());
                }
                continue;
            }
            $value = [$I, $this->getScenario(), $example][$i] ?? null;
            if ($value) {
                $defaults[$i] = $value;
            }
        }
        $reflection->invokeArgs($this->testInstance, $di->resolve($reflection, $defaults));
    }

    public static function humanize(string $method): string
    {
        return trim(mb_strtolower(preg_replace('~(?<=[a-z\d])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])|_~', ' ', $method)));
    }

    protected function getImplementation(): array
    {
        return [$this->testInstance::class, $this->testMethod];
    }

    public function getTestInstance(): object
    {
        return $this->testInstance;
    }

    public function getTestMethod(): string
    {
        return $this->testMethod;
    }

    public function getSourceCode(): string
    {
        static $file = null, $lines = [];
        $method = new \ReflectionMethod($this->testInstance, $this->testMethod);
        if ($file !== $method->getFileName()) {
            $lines = file($file = $method->getFileName());
        }
        return implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
    }

    public function getSignature(): string
    {
        return $this->testInstance::class . ":$this->testMethod";
    }

    public function toString(): string
    {
        return ReflectionHelper::getClassShortName($this->testInstance) . ': ' . ucfirst($this->getMetadata()->getFeature()) . Descriptor::exampleSuffix($this->getMetadata());
    }
}

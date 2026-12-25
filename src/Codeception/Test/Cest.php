<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Example;
use Codeception\Exception\ConfigurationException;
use Codeception\Exception\InvalidTestException;
use Codeception\Internal\Attributes;
use Codeception\Lib\Parser;
use Codeception\Util\ReflectionHelper;
use PHPUnit\Framework\IncompleteTest;
use PHPUnit\Framework\SkippedTest;

class Cest extends ScenarioTest
{
    /** @var \Throwable[] */
    public private(set) array $hookFailures = [];

    public function __construct(private readonly object $testInstance, private readonly string $testMethod, string $file)
    {
        $metadata = $this->getMetadata();
        $metadata->setName($testMethod);
        $metadata->setFilename($file);
        $metadata->setFeature(self::humanize($testMethod));
        $metadata->setParams(Attributes::ofMethod(new \ReflectionClass($testInstance), $testMethod));
    }

    public function preload(): void
    {
        $file = new \ReflectionMethod($this->testInstance, $this->testMethod)->getFileName() ?: $this->getFileName();
        if (!Parser::mayHaveTitles($file)) {
            return;
        }
        new Parser($this->getScenario(), $this->getMetadata())->parseFeature($this->getSourceCode());
    }

    public function test(): void
    {
        $I = $this->createActor();
        $failures = [];
        try {
            $this->callHook('_before', $I);
            $this->callWithHooks($this->testMethod, $I);
            $this->callHook('_passed', $I);
        } catch (\Throwable $failure) {
            $failures[] = $failure;
            try {
                self::isBlocked($failure) || $this->callHook('_failed', $I);
            } catch (\Throwable $failure) {
                $failures[] = $failure;
            }
        }
        try {
            $this->callHook('_after', $I);
        } catch (\Throwable $failure) {
            $failures[] = $failure;
        }
        if (!$failures) {
            return;
        }
        $failure = array_find($failures, static fn(\Throwable $failure) => !self::isBlocked($failure)) ?? $failures[0];
        $this->hookFailures = array_values(array_filter($failures, static fn(\Throwable $other) => $other !== $failure && !self::isBlocked($other)));
        throw $failure;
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
        method_exists($this->testInstance, $method) || throw new InvalidTestException("Method $method() of #[Before] or #[After] does not exist in " . $this->testInstance::class);
        $hooks = $method === $this->testMethod ? $this->metadata?->getParam() : Attributes::ofMethod(new \ReflectionClass($this->testInstance), $method);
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
        $metadata = $this->getMetadata();
        $metadata->getDi()->injectDependencies($this->testInstance);
        foreach ($metadata->getParam('prepare') ?? [] as $method) {
            $this->call($method, null);
        }
    }

    private function call(string $method, ?object $I): void
    {
        $reflection = new \ReflectionMethod($this->testInstance, $method);
        $metadata = $this->getMetadata();
        $di = $metadata->getDi();
        $data = $metadata->getCurrent('example');
        $example = $data ? new Example($data) : null;
        $example && $di->set($example);
        $defaults = [];
        foreach ($reflection->getParameters() as $i => $parameter) {
            $class = ReflectionHelper::getClassFromParameter($parameter);
            if ($class !== null) {
                if (is_a($class, \Codeception\Actor::class, true)) {
                    $I || throw new ConfigurationException("$method() of {$this->getSignature()} needs an actor, but the configuration of its suite has none. Set `actor:` there");
                    $defaults[$i] = $I instanceof $class ? $I : $this->createActor($class);
                }
                continue;
            }
            $value = [$I, $this->getScenario(), $example][$i] ?? null;
            if ($value && !$parameter->isOptional()) {
                $defaults[$i] = $value;
            }
        }
        $isComplete = count($defaults) === $reflection->getNumberOfParameters() && !$reflection->isVariadic();
        $reflection->invokeArgs($reflection->isStatic() ? null : $this->testInstance, $isComplete ? $defaults : $di->resolve($reflection, $defaults));
    }

    public static function humanize(string $method): string
    {
        return Descriptor::humanize($method);
    }

    public function getSpecFromMethod(): string
    {
        return self::humanize($this->testMethod);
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
        $path = $method->getFileName() ?: $this->getFileName();
        if ($file !== $path) {
            $lines = file($file = $path);
        }
        return implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
    }

    public function getSignature(): string
    {
        return $this->testInstance::class . ":$this->testMethod";
    }

    public function toString(): string
    {
        $metadata = $this->getMetadata();
        return ReflectionHelper::getClassShortName($this->testInstance) . ': ' . mb_ucfirst($metadata->getFeature()) . Descriptor::exampleSuffix($metadata);
    }
}

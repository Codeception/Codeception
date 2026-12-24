<?php

declare(strict_types=1);

namespace Codeception\Lib;

use Codeception\Exception\InjectionException;
use Codeception\Module;

class Di
{
    public const string DEFAULT_INJECT_METHOD_NAME = '_inject';

    /** @var array<string, object|null> */
    private array $instances = [];

    public function __construct(private readonly ?self $parent = null)
    {
    }

    public function get(string $class): ?object
    {
        $class = ltrim($class, '\\');
        return $this->instances[$class] ?? $this->parent?->get($class);
    }

    public function set(object $instance, ?string $class = null): void
    {
        $this->instances[$class ?? $instance::class] = $instance;
    }

    public function instantiate(string $class, ?array $arguments = null, string $injectMethod = self::DEFAULT_INJECT_METHOD_NAME): ?object
    {
        $class = ltrim($class, '\\');
        if ($arguments === null) {
            if ($known = $this->get($class)) {
                return $known;
            }
            if (array_key_exists($class, $this->instances)) {
                throw new InjectionException("Failed to resolve cyclic dependencies for class '$class'");
            }
        }
        class_exists($class) || interface_exists($class) || throw new InjectionException("Class \"$class\" does not exist");
        $reflection = new \ReflectionClass($class);
        if (!$reflection->isInstantiable()) {
            return null;
        }
        $this->instances[$class] = null;
        try {
            $constructor = $reflection->getConstructor();
            $object = new $class(...$arguments ?? ($constructor ? $this->resolve($constructor) : []));
            $this->injectDependencies($object, $injectMethod);
            return $this->instances[$class] = $object;
        } finally {
            if ($this->instances[$class] === null) {
                unset($this->instances[$class]);
            }
        }
    }

    public function injectDependencies(object $object, string $method = self::DEFAULT_INJECT_METHOD_NAME, array $defaults = []): void
    {
        if (method_exists($object, $method)) {
            $reflection = new \ReflectionMethod($object, $method);
            $reflection->invokeArgs($object, $this->resolve($reflection, $defaults));
        }
    }

    /** @return list<mixed> */
    public function resolve(\ReflectionFunctionAbstract $function, array $defaults = []): array
    {
        $arguments = [];
        foreach ($function->getParameters() as $i => $parameter) {
            $type = $parameter->getType();
            $class = $type instanceof \ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
            $class = match (true) {
                $class === 'self' => $function->getDeclaringClass()->name,
                $class === 'parent' => $function->getDeclaringClass()->getParentClass()->name,
                default => $class,
            };
            if ($parameter->isVariadic()) {
                break;
            }
            $arguments[] = match (true) {
                array_key_exists($i, $defaults) => $defaults[$i],
                $class !== null && ($known = $this->get($class)) !== null => $known,
                $parameter->isDefaultValueAvailable() => $class === null || is_subclass_of($class, Module::class) || !class_exists($class)
                    ? $parameter->getDefaultValue()
                    : $this->instantiate($class) ?? $parameter->getDefaultValue(),
                $class !== null => $this->need($class, $function),
                default => throw new InjectionException(self::nameOf($function) . ": Parameter '{$parameter->getName()}' must have default value"),
            };
        }
        return $arguments;
    }

    private function need(string $class, \ReflectionFunctionAbstract $function): object
    {
        try {
            return $this->instantiate($class) ?? throw new InjectionException("Failed to resolve dependency '$class'");
        } catch (InjectionException $e) {
            throw new InjectionException(self::nameOf($function) . ": {$e->getMessage()}", previous: $e);
        }
    }

    private static function nameOf(\ReflectionFunctionAbstract $function): string
    {
        return ($function instanceof \ReflectionMethod ? "$function->class::" : '') . "$function->name()";
    }
}

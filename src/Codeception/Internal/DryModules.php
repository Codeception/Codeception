<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Lib\Di;
use Codeception\Lib\ModuleContainer;
use Codeception\Module;
use Codeception\Stub;
use Codeception\Util\Maybe;

final class DryModules extends ModuleContainer
{
    /** Interfaces that PHP doesn't let classes implement. */
    private const array RESERVED = ['DateTimeInterface', 'Throwable', 'Traversable', 'UnitEnum', 'BackedEnum'];

    public function __construct(private readonly ModuleContainer $modules)
    {
        parent::__construct(new Di());
    }

    public function moduleForAction(string $action): object
    {
        $module = $this->modules->moduleForAction($action);
        $method = $module::$aliases[$action] ?? $action;
        return $this->returning(self::valueOf(new \ReflectionMethod($module, $method)->getReturnType(), $module));
    }

    private function returning(mixed $result): Module
    {
        return new class ($this, $result) extends Module {
            public function __construct(ModuleContainer $container, private readonly mixed $result)
            {
                parent::__construct($container);
            }

            public function __call(string $action, array $arguments): mixed
            {
                return $this->result;
            }
        };
    }

    public function getModule(string $name): Module
    {
        $this->modules->getModule($name);
        return $this->returning(new Maybe());
    }

    private static function valueOf(?\ReflectionType $type, Module $module): mixed
    {
        $names = match (true) {
            $type instanceof \ReflectionNamedType => [$type->getName()],
            $type instanceof \ReflectionUnionType => array_map(strval(...), $type->getTypes()),
            default => ['mixed'],
        };
        $defaults = ['mixed' => new Maybe(), 'object' => new Maybe(), 'string' => '', 'int' => 0, 'float' => 0.0, 'array' => [], 'iterable' => [], 'bool' => true, 'true' => true, 'false' => false];
        foreach ($defaults as $name => $value) {
            if (in_array($name, $names, true)) {
                return $value;
            }
        }
        $class = match ($names[0]) {
            'self', 'static' => $module::class,
            'parent' => get_parent_class($module),
            default => $names[0],
        };
        if (!class_exists($class) && !interface_exists($class)) {
            return null;
        }
        $reflection = new \ReflectionClass($class);
        return match (true) {
            !$reflection->isInternal() || $reflection->isInterface() && !in_array($class, self::RESERVED, true) => $reflection->isFinal() ? null : Stub::makeEmpty($class),
            $reflection->isInstantiable() && !$reflection->isFinal() => $reflection->newInstanceWithoutConstructor(),
            default => null,
        };
    }
}

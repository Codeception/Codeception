<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Lib\Di;
use Codeception\Lib\ModuleContainer;
use Codeception\Module;
use Codeception\Stub;
use Codeception\Util\Maybe;
use PHPUnit\Framework\MockObject\Stub as Double;

final class DryModules extends ModuleContainer
{
    /** Interfaces that PHP doesn't let classes implement. */
    private const array RESERVED = ['DateTimeInterface', 'Throwable', 'Traversable', 'UnitEnum', 'BackedEnum'];

    public function __construct(private readonly ModuleContainer $modules)
    {
        parent::__construct(new Di());
    }

    public function moduleForAction(string $action): ?Module
    {
        $module = $this->modules->moduleForAction($action);
        return $module instanceof Module ? $this->returning(self::valueOf(new \ReflectionMethod($module, $module::$aliases[$action] ?? $action)->getReturnType(), $module)) : null;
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
        if ($type instanceof \ReflectionIntersectionType) {
            return self::valueOfAll(array_map(strval(...), $type->getTypes()));
        }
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
        $class = in_array($names[0], ['self', 'static', 'parent'], true) ? $module::class : $names[0];
        return self::double($class);
    }

    private static function double(string $class): ?object
    {
        if (!class_exists($class) && !interface_exists($class)) {
            return null;
        }
        $reflection = new \ReflectionClass($class);
        return match (true) {
            !$reflection->isInternal() || ($reflection->isInterface() && !in_array($class, self::RESERVED, true)) => $reflection->isFinal() || !PhpUnit::isInstalled() ? null : Stub::makeEmpty($class),
            $reflection->isInstantiable() && !$reflection->isFinal() => $reflection->newInstanceWithoutConstructor(),
            default => null,
        };
    }

    private static function valueOfAll(array $types): ?object
    {
        $maybe = new Maybe();
        if (array_all($types, static fn(string $type) => $maybe instanceof $type)) {
            return $maybe;
        }
        $types = array_filter($types, static fn(string $type) => !is_a($type, Double::class, true) && !array_any($types, static fn(string $other) => is_subclass_of($other, $type)));
        if (count($types) === 1) {
            return self::double(current($types));
        }
        $classes = array_filter($types, class_exists(...));
        $interfaces = array_diff($types, $classes);
        if (array_intersect($interfaces, self::RESERVED) || array_any($classes, static fn(string $class) => new \ReflectionClass($class)->isFinal() || new \ReflectionClass($class)->isReadOnly())) {
            return null;
        }
        $name = 'Intersection' . md5(implode('&', $types));
        class_exists($name) || eval("abstract class $name" . ($classes ? ' extends \\' . implode('', $classes) : '') . ' implements \\' . implode(', \\', $interfaces) . ' {}');
        return self::double($name);
    }
}

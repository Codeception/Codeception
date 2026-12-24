<?php

declare(strict_types=1);

namespace Codeception\Util;

class ReflectionHelper
{
    public static function readPrivateProperty(object $object, string $property, ?string $class = null): mixed
    {
        return new \ReflectionProperty($class ?? self::declaringClass($object, $property), $property)->getValue($object);
    }

    public static function setPrivateProperty(object $object, string $property, mixed $value, ?string $class = null): void
    {
        new \ReflectionProperty($class ?? self::declaringClass($object, $property), $property)->setValue($object, $value);
    }

    public static function invokePrivateMethod(?object $object, string $method, array $args = [], ?string $class = null): mixed
    {
        $reflection = new \ReflectionMethod($class ?? $object::class, $method);
        return $reflection->invokeArgs($reflection->isStatic() ? null : $object, $args);
    }

    private static function declaringClass(object $object, string $property): string
    {
        for ($class = $object::class; $class; $class = get_parent_class($class)) {
            if (property_exists($class, $property)) {
                return $class;
            }
        }
        return $object::class;
    }

    public static function getClassShortName(object $object): string
    {
        return new \ReflectionClass($object)->getShortName();
    }

    public static function getClassFromParameter(\ReflectionParameter $parameter): ?string
    {
        $type = $parameter->getType();
        $name = $type instanceof \ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
        return match ($name) {
            'self' => $parameter->getDeclaringClass()->name,
            'parent' => $parameter->getDeclaringClass()->getParentClass()->name,
            default => $name,
        };
    }

    public static function getDefaultValue(\ReflectionParameter $parameter): string
    {
        if (!$parameter->isDefaultValueAvailable()) {
            $type = $parameter->getType();
            return match ($type instanceof \ReflectionNamedType && !$type->allowsNull() ? $type->getName() : null) {
                'string' => "''",
                'array' => '[]',
                'bool' => 'false',
                'int', 'float' => '0',
                default => 'null',
            };
        }
        if ($parameter->isDefaultValueConstant()) {
            $constant = $parameter->getDefaultValueConstantName();
            if (!str_contains($constant, '::')) {
                return '\\' . (defined($constant) ? $constant : substr(strrchr($constant, '\\'), 1));
            }
            [$class, $name] = explode('::', $constant);
            $reflection = new \ReflectionClassConstant(match ($class) {
                'self', 'static' => $parameter->getDeclaringClass()->name,
                'parent' => $parameter->getDeclaringClass()->getParentClass()->name,
                default => $class,
            }, $name);
            return $reflection->isPublic() ? "\\$reflection->class::$name" : self::phpEncodeValue($reflection->getValue());
        }
        return self::phpEncodeValue($parameter->getDefaultValue());
    }

    public static function phpEncodeValue(mixed $value): string
    {
        return match (true) {
            is_array($value) => self::phpEncodeArray($value),
            is_object($value) && !$value instanceof \UnitEnum => 'null',
            default => var_export($value, true),
        };
    }

    public static function phpEncodeArray(array $array): string
    {
        return '[' . implode(', ', array_map(
            static fn(int|string $key, mixed $value) => (array_is_list($array) ? '' : var_export($key, true) . ' => ') . self::phpEncodeValue($value),
            array_keys($array),
            $array,
        )) . ']';
    }

    public static function encodeAttributes(\ReflectionFunctionAbstract|\ReflectionParameter $reflection): array
    {
        return array_map(static fn(\ReflectionAttribute $attribute) => "#[\\{$attribute->getName()}(" . implode(', ', array_map(
            static fn(int|string $name, mixed $value) => (is_string($name) ? "$name: " : '') . self::phpEncodeValue($value),
            array_keys($attribute->getArguments()),
            $attribute->getArguments(),
        )) . ')]', $reflection->getAttributes());
    }
}

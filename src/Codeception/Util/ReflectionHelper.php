<?php

declare(strict_types=1);

namespace Codeception\Util;

class ReflectionHelper
{
    public static function readPrivateProperty(object $object, string $property, ?string $class = null): mixed
    {
        return self::property($object, $property, $class)->getValue($object);
    }

    public static function setPrivateProperty(object $object, string $property, mixed $value, ?string $class = null): void
    {
        self::property($object, $property, $class)->setValue($object, $value);
    }

    public static function invokePrivateMethod(?object $object, string $method, array $args = [], ?string $class = null): mixed
    {
        $reflection = new \ReflectionMethod($class ?? $object ?? throw new \InvalidArgumentException("$method() can't be called without an object or a class"), $method);
        return $reflection->invokeArgs($reflection->isStatic() ? null : $object, $args);
    }

    private static function property(object $object, string $name, ?string $class): \ReflectionProperty
    {
        if ($class !== null) {
            return class_exists($class) ? new \ReflectionProperty($class, $name) : throw new \ReflectionException("Class \"$class\" does not exist");
        }
        for ($class = $object::class; $class; $class = get_parent_class($class)) {
            if (property_exists($class, $name)) {
                return new \ReflectionProperty($class, $name);
            }
        }
        return new \ReflectionProperty($object, $name);
    }

    public static function getClassShortName(object $object): string
    {
        return new \ReflectionClass($object)->getShortName();
    }

    public static function getClassFromParameter(\ReflectionParameter $parameter): ?string
    {
        $type = $parameter->getType();
        return $type instanceof \ReflectionNamedType && !$type->isBuiltin() ? self::className($type->getName(), $parameter) : null;
    }

    private static function className(string $name, \ReflectionParameter $parameter): ?string
    {
        $class = $parameter->getDeclaringClass();
        return match ($name) {
            'self' => $class?->name,
            'parent' => ($class?->getParentClass() ?: null)?->name,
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
        $constant = $parameter->getDefaultValueConstantName();
        if ($constant === null || $constant === '__CLASS__') {
            return self::phpEncodeValue($parameter->getDefaultValue());
        }
        if (!str_contains($constant, '::')) {
            return '\\' . (defined($constant) ? $constant : array_reverse(explode('\\', $constant))[0]);
        }
        [$class, $name] = explode('::', $constant);
        $constant = self::className($class, $parameter) . "::$name";
        return defined($constant) ? "\\$constant" : self::phpEncodeValue($parameter->getDefaultValue()); // private and protected ones are not defined here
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

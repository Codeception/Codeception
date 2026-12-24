<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Actor;
use Codeception\Exception\InvalidTestException;
use Codeception\Internal\Attributes;
use Codeception\Lib\Di;
use Codeception\Lib\Notification;

class DataProvider
{
    /** @return array<int|string, mixed>|null */
    public static function getDataForMethod(\ReflectionMethod $method, ?\ReflectionClass $class = null, ?Actor $I = null): ?array
    {
        $class ??= $method->getDeclaringClass();
        $params = Attributes::ofMethod($method->class, $method->name);
        $providers = $params['dataprovider'] ?? [];
        $data = $params['example'] ?? null;
        foreach ($providers as $annotation) {
            [$providerClass, $name] = self::parseDataProviderAnnotation($annotation, $class->name, $method->name);
            $provider = class_exists($providerClass) ? new \ReflectionClass($providerClass) : null;
            if (!$provider?->hasMethod($name)) {
                throw new InvalidTestException("DataProvider '$annotation' for {$class->name}::{$method->name} is invalid or not callable");
            }
            $data ??= [];
            $sets = self::call($provider->getMethod($name), $providerClass, $I);
            is_iterable($sets) || throw new InvalidTestException("DataProvider '$annotation' for {$class->name}::{$method->name} must return iterable data, got " . gettype($sets));
            foreach ($sets as $key => $value) {
                is_string($key) && !array_key_exists($key, $data) ? $data[$key] = $value : $data[] = $value;
            }
        }
        $data === [] && Notification::warning('Data providers returned nothing', "$class->name::$method->name");
        return $data;
    }

    private static function call(\ReflectionMethod $provider, string $class, ?Actor $I): mixed
    {
        $reflection = new \ReflectionClass($class);
        $object = match (true) {
            $provider->isStatic() => null,
            $reflection->isSubclassOf(\PHPUnit\Framework\TestCase::class) => $reflection->newInstance($provider->name),
            (bool) $reflection->getConstructor()?->getNumberOfRequiredParameters() => $reflection->newInstanceWithoutConstructor(),
            default => $reflection->newInstance(),
        };
        $di = new Di();
        $defaults = [];
        foreach ($provider->getParameters() as $i => $parameter) {
            $type = $parameter->getType();
            if (!$type && !$parameter->isDefaultValueAvailable() || $type instanceof \ReflectionNamedType && $I instanceof ($type->getName())) {
                $defaults[$i] = $I;
            }
        }
        return $provider->invokeArgs($object, $di->resolve($provider, $defaults));
    }

    /** @return array{string, string} */
    public static function parseDataProviderAnnotation(string $annotation, string $class, string $method): array
    {
        $parts = explode('::', $annotation);
        return match (count($parts)) {
            1 => [$class, $annotation],
            2 => [ltrim($parts[0], '\\'), $parts[1]],
            default => throw new InvalidTestException("Data provider \"$annotation\" specified for $class::$method is invalid"),
        };
    }
}

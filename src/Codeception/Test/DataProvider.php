<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Actor;
use Codeception\Exception\InvalidTestException;
use Codeception\Internal\Attributes;
use Codeception\Internal\Terminated;
use Codeception\Lib\Di;
use Codeception\Lib\Notification;
use Codeception\Util\Annotation;
use Codeception\Util\ReflectionHelper;

class DataProvider
{
    /** @return array<int|string, mixed>|null */
    public static function getDataForMethod(\ReflectionMethod $method, ?\ReflectionClass $class = null, ?Actor $I = null): ?array
    {
        $class ??= $method->getDeclaringClass();
        $params = Attributes::ofMethod($method->class, $method->name);
        $data = isset($params['example'])
            ? array_map(static fn(mixed $example) => is_string($example) ? Annotation::arrayValue($example) : $example, $params['example'])
            : null;
        foreach ($params['dataprovider'] ?? [] as $annotation) {
            $isClosure = $annotation instanceof \Closure;
            $title = 'DataProvider' . ($isClosure ? 'Closure' : " '$annotation'") . " for {$class->name}::{$method->name}";
            [$providerClass, $name] = $isClosure ? [null, null] : self::parseDataProviderAnnotation($annotation, $class->name, $method->name);
            $provider = !$isClosure && class_exists($providerClass) ? new \ReflectionClass($providerClass) : null;
            $isClosure || $provider?->hasMethod($name) || throw new InvalidTestException("$title is invalid or not callable");
            $data ??= [];
            try {
                $sets = $isClosure ? $annotation() : self::call($provider->getMethod($name), $providerClass, $I);
                is_iterable($sets) || throw new InvalidTestException("$title must return iterable data, got " . get_debug_type($sets));
                foreach ($sets as $key => $value) {
                    is_string($key) && !array_key_exists($key, $data) ? $data[$key] = $value : $data[] = $value;
                }
            } catch (InvalidTestException | Terminated $e) {
                throw $e;
            } catch (\Throwable $e) {
                throw new InvalidTestException("$title has failed: {$e->getMessage()}", previous: $e);
            }
        }
        $data === [] && Notification::warning('Data providers returned nothing for', "$class->name::$method->name");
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
            $type = ReflectionHelper::getClassFromParameter($parameter);
            $isActor = $type === null
                ? $i === 0 && in_array((string) $parameter->getType(), ['', 'mixed'], true) && ($I || !$parameter->isOptional())
                : $I instanceof $type;
            if ($isActor) {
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
            2 => [ltrim($parts[0], '\\') ?: $class, $parts[1]],
            default => throw new InvalidTestException("Data provider \"$annotation\" specified for $class::$method is invalid"),
        };
    }
}

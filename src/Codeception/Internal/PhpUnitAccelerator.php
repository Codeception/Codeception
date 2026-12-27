<?php

declare(strict_types=1);

namespace Codeception\Internal;

use PHPUnit\Event\Facade;

final class PhpUnitAccelerator
{
    public static function start(): bool
    {
        try {
            $property = new \ReflectionProperty(Facade::class, 'emitter');
            $type = $property->getType();
            $emitter = $type instanceof \ReflectionNamedType && interface_exists($type->getName()) ? self::silent(new \ReflectionClass($type->getName())) : null;
            if (!$emitter || $property->isStatic() || $property->isReadOnly()) {
                return false;
            }
            // the replaced emitter still sends the end of tests, which would pile up
            new \ReflectionMethod(Facade::class, 'deferredDispatcher')->invoke(Facade::instance())->flush();
            $property->setValue(Facade::instance(), $emitter);
            return Facade::emitter() === $emitter;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Declaring a class that doesn't fit its interface is a fatal error, which can't be caught. */
    private static function silent(\ReflectionClass $interface): ?object
    {
        if ($interface->getInterfaceNames() !== [] || $interface->getProperties() !== []) {
            return null;
        }
        $code = '';
        foreach ($interface->getMethods() as $method) {
            if (str_starts_with($method->name, '__') || $method->isStatic() || $method->returnsReference() || (string) $method->getReturnType() !== 'void' || array_any($method->getParameters(), static fn(\ReflectionParameter $parameter) => $parameter->isPassedByReference())) {
                return null;
            }
            $reaction = $method->name === 'testPrepared' ? '\\' . PhpUnit::class . '::forgetDeprecations();' : '';
            $code .= "public function $method->name(mixed ...\$_): void { $reaction }";
        }
        return eval("return new class implements \\$interface->name { $code };");
    }
}

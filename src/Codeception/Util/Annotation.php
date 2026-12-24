<?php

declare(strict_types=1);

namespace Codeception\Util;

use Codeception\Exception\InvalidTestException;

class Annotation
{
    private \ReflectionClass|\ReflectionMethod $item;

    final public function __construct(private readonly \ReflectionClass $class)
    {
        $this->item = $class;
    }

    public static function forClass(object|string $class): static
    {
        is_object($class) || class_exists($class) || interface_exists($class) || trait_exists($class) || throw new \ReflectionException("Class \"$class\" does not exist");
        return new static(new \ReflectionClass($class));
    }

    public static function forMethod(object|string $class, string $method): static
    {
        return static::forClass($class)->method($method);
    }

    public function method(string $method): static
    {
        $this->item = $this->class->getMethod($method);
        return $this;
    }

    public function fetch(string $annotation): ?string
    {
        $value = $this->fetchAll($annotation)[0] ?? null;
        return $value === null ? null : (string) $value;
    }

    public function fetchAll(string $annotation): array
    {
        $name = 'Codeception\Attribute\\' . ($annotation === 'example' ? 'Examples' : ucfirst($annotation));
        $attributes = array_filter($this->attributes(), static fn(\ReflectionAttribute $attribute) => strcasecmp($attribute->getName(), $name) === 0);
        return $attributes
            ? array_merge(...array_map(static fn(\ReflectionAttribute $attribute) => $attribute->getArguments(), array_values($attributes)))
            : self::fetchAnnotationsFromDocblock($annotation, (string) $this->item->getDocComment());
    }

    /** @return \ReflectionAttribute[] */
    public function attributes(): array
    {
        return array_filter($this->item->getAttributes(), static fn(\ReflectionAttribute $attribute) => str_starts_with($attribute->getName(), 'Codeception\Attribute\\'));
    }

    /** @return string[] */
    public static function fetchAnnotationsFromDocblock(string $annotation, string $docblock): array
    {
        return self::fetchAllAnnotationsFromDocblock($docblock)[$annotation] ?? [];
    }

    /** @return array<string, string[]> */
    public static function fetchAllAnnotationsFromDocblock(string $docblock): array
    {
        preg_match_all('~(?:^|\*|//|\#|\h)\h*@(\w+)\b\h*(.*?)\h*(?:\*/)?\h*\r?$~m', $docblock, $matches, PREG_SET_ORDER);
        $annotations = [];
        foreach ($matches as [, $name, $value]) {
            $annotations[$name][] = $value;
        }
        return $annotations;
    }

    public static function arrayValue(string $annotation): array
    {
        if (($data = json_decode($annotation, true)) !== null) {
            return (array) $data;
        }
        if (preg_match('~^[\[{]~', $annotation)) {
            throw new InvalidTestException("Invalid JSON in annotation: $annotation");
        }
        $data = [];
        preg_match_all('~(?:(\w+)\s*=\s*)?("(?:[^"\\\\]|\\\\.)*"|[^\s,]+)~', preg_replace('~^\(\s*(.*?)\s*\)$~s', '$1', $annotation) ?? $annotation, $matches, PREG_SET_ORDER);
        foreach ($matches as [, $key, $value]) {
            $value = $value[0] === '"' ? substr($value, 1, -1) : json_decode($value, true) ?? $value;
            $key === '' ? $data[] = $value : $data[$key] = $value;
        }
        return $data;
    }
}

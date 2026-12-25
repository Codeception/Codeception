<?php

declare(strict_types=1);

namespace Codeception\Util;

use Codeception\Attribute\Examples;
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
        $values = $this->fetchAll($annotation);
        $value = $values[0] ?? ($this->attributesNamed($annotation) ? '' : null);
        $value = is_array($value) ? reset($value) : $value;
        return $value === null ? null : (string) $value;
    }

    public function fetchAll(string $annotation): array
    {
        $attributes = $this->attributesNamed($annotation);
        if (!$attributes) {
            return self::fetchAnnotationsFromDocblock($annotation, (string) $this->item->getDocComment());
        }
        $arguments = array_map(static fn(\ReflectionAttribute $attribute) => $attribute->getArguments(), $attributes);
        // a single attribute that only contains arrays is a list of rows
        $areRows = $attributes[0]->getName() === Examples::class && !(count($arguments) === 1 && array_is_list($arguments[0]) && array_all($arguments[0], static fn(mixed $argument) => is_array($argument)));
        return $areRows ? $arguments : array_merge(...$arguments);
    }

    private function attributesNamed(string $annotation): array
    {
        $name = 'Codeception\Attribute\\' . ($annotation === 'example' ? 'Examples' : ucfirst($annotation));
        return array_values(array_filter($this->attributes(), static fn(\ReflectionAttribute $attribute) => strcasecmp($attribute->getName(), $name) === 0));
    }

    /** @return \ReflectionAttribute[] */
    public function attributes(): array
    {
        return array_filter($this->item->getAttributes(), static fn(\ReflectionAttribute $attribute) => str_starts_with($attribute->getName(), 'Codeception\Attribute\\'));
    }

    /** @return string[] */
    public static function fetchAnnotationsFromDocblock(string $annotation, string $docblock): array
    {
        return array_column(self::matches(preg_quote($annotation, '~') . '(?!\w)', $docblock), 2);
    }

    /** @return array<string, string[]> */
    public static function fetchAllAnnotationsFromDocblock(string $docblock): array
    {
        $annotations = [];
        foreach (self::matches('\w+\b', $docblock) as [, $name, $value]) {
            $annotations[$name][] = $value;
        }
        return $annotations;
    }

    private static function matches(string $name, string $docblock): array
    {
        preg_match_all("~(?:^|\*|//|\#|\h)\h*@($name)\h*(.*?)\h*(?:\*/)?\h*\r?$~m", $docblock, $matches, PREG_SET_ORDER);
        return $matches;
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

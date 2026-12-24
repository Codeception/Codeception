<?php

declare(strict_types=1);

namespace Codeception\Util;

class Maybe implements \ArrayAccess, \IteratorAggregate, \JsonSerializable, \Countable, \Stringable
{
    public function __construct(private mixed $value = null)
    {
    }

    public function value(): mixed
    {
        return is_array($this->value) ? array_map(static fn(mixed $item) => $item instanceof self ? $item->value() : $item, $this->value) : $this->value;
    }

    public function __toString(): string
    {
        return is_scalar($this->value) || $this->value instanceof \Stringable ? (string) $this->value : ($this->value === null ? '?' : (string) json_encode($this->value));
    }

    private function isArray(): bool
    {
        return is_array($this->value) || $this->value instanceof \ArrayAccess;
    }

    public function __get(string $name): self
    {
        return new self(is_object($this->value) ? $this->value->$name ?? null : (is_array($this->value) ? $this->value[$name] ?? null : null));
    }

    public function __set(string $name, mixed $value): void
    {
        if (is_object($this->value)) {
            $this->value->$name = $value;
        } elseif (is_array($this->value)) {
            $this->value[$name] = $value;
        }
    }

    public function __unset(string $name): void
    {
        if (is_object($this->value)) {
            unset($this->value->$name);
        } elseif (is_array($this->value)) {
            unset($this->value[$name]);
        }
    }

    public function __call(string $method, array $arguments): mixed
    {
        return is_object($this->value) && is_callable([$this->value, $method]) ? $this->value->$method(...$arguments) : new self();
    }

    public function __clone()
    {
        if (is_object($this->value)) {
            $this->value = clone $this->value;
        }
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->isArray() && isset($this->value[$offset]);
    }

    public function offsetGet(mixed $offset): self
    {
        return new self($this->isArray() ? $this->value[$offset] ?? null : null);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if ($this->isArray()) {
            $offset === null ? $this->value[] = $value : $this->value[$offset] = $value;
        }
    }

    public function offsetUnset(mixed $offset): void
    {
        if ($this->isArray()) {
            unset($this->value[$offset]);
        }
    }

    public function getIterator(): \Traversable
    {
        return $this->value instanceof \Traversable ? $this->value : new \ArrayIterator(is_array($this->value) ? $this->value : []);
    }

    public function count(): int
    {
        return is_countable($this->value) ? count($this->value) : 0;
    }

    public function jsonSerialize(): mixed
    {
        return $this->value();
    }
}

<?php

declare(strict_types=1);

namespace Codeception;

class Example extends \ArrayObject
{
    public function offsetExists(mixed $key): bool
    {
        return array_key_exists($key, $this->getArrayCopy());
    }

    public function offsetGet(mixed $key): mixed
    {
        return $this->offsetExists($key) ? parent::offsetGet($key) : throw new \PHPUnit\Framework\AssertionFailedError("Example $key doesn't exist");
    }
}

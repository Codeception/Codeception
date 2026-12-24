<?php

declare(strict_types=1);

namespace Codeception\Attribute;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class Examples
{
    public function __construct(mixed ...$examples)
    {
    }
}

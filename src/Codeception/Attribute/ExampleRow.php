<?php

declare(strict_types=1);

namespace Codeception\Attribute;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class ExampleRow
{
    public function __construct(mixed ...$values)
    {
    }
}

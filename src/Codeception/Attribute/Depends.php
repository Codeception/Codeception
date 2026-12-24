<?php

declare(strict_types=1);

namespace Codeception\Attribute;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class Depends
{
    public function __construct(string ...$testNames)
    {
    }
}

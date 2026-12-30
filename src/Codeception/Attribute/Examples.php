<?php

declare(strict_types=1);

namespace Codeception\Attribute;

use Attribute;

/**
 * @deprecated Use #[ExampleRow] instead, it always describes exactly one example.
 *             #[Examples] will be removed in a future major version.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class Examples
{
    public function __construct(mixed ...$values)
    {
    }
}

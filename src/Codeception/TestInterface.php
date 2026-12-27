<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Test\Metadata;

interface TestInterface
{
    public function getMetadata(): Metadata;

    public function toString(): string;
}

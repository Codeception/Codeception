<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Test\Metadata;

interface TestInterface extends \PHPUnit\Framework\Test
{
    public function getMetadata(): Metadata;
}

<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Test\Metadata;

interface TestInterface extends \PHPUnit\Framework\Test, \PHPUnit\Framework\SelfDescribing
{
    public function getMetadata(): Metadata;
}

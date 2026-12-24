<?php

declare(strict_types=1);

namespace Codeception\Test\Interfaces;

interface Descriptive extends \PHPUnit\Framework\SelfDescribing
{
    public function getFileName(): string;

    public function getSignature(): string;
}

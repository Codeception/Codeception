<?php

declare(strict_types=1);

namespace Codeception\Test\Interfaces;

interface Descriptive
{
    public function getFileName(): string;

    public function getSignature(): string;

    public function toString(): string;
}

<?php

declare(strict_types=1);

namespace Codeception\Step\Argument;

interface FormattedOutput
{
    public function getOutput(): string;
}

<?php

declare(strict_types=1);

namespace Codeception\Step\Argument;

class PasswordArgument implements FormattedOutput, \Stringable
{
    public function __construct(#[\SensitiveParameter] private readonly string $password)
    {
    }

    public function getOutput(): string
    {
        return '******';
    }

    public function __toString(): string
    {
        return $this->password;
    }
}

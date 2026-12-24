<?php

declare(strict_types=1);

namespace Codeception;

interface CustomCommandInterface
{
    public static function getCommandName(): string;
}

<?php

declare(strict_types=1);

namespace Tests\Support\Double;

use Codeception\Lib\Connector\Shared\PhpSuperGlobalsConverter;

final class Connector
{
    use PhpSuperGlobalsConverter {
        remapFiles as public;
        remapRequestParameters as public;
    }
}

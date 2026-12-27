<?php

declare(strict_types=1);

namespace Codeception\Test\Loader;

interface ClaimsFiles extends LoaderInterface
{
    public function claims(string $filename): bool;
}

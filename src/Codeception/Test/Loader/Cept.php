<?php

declare(strict_types=1);

namespace Codeception\Test\Loader;

use Codeception\Test\Cept as CeptTest;

class Cept implements LoaderInterface
{
    private array $tests = [];

    public function getPattern(): string
    {
        return '~Cept\.php$~';
    }

    public function loadTests(string $filename): void
    {
        $test = new CeptTest(basename($filename, 'Cept.php'), $filename);
        $test->preload();
        $this->tests[] = $test;
    }

    public function getTests(): array
    {
        return $this->tests;
    }
}

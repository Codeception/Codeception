<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * @SuppressWarnings(PHPMD)
*/
class CodeTester extends \Codeception\Actor
{
    use _generated\CodeTesterActions;

    public function codeGuyMethod(): string
    {
        return 'codeGuyMethod() exists';
    }
}

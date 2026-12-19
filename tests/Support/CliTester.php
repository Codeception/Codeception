<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * @SuppressWarnings(PHPMD)
*/
class CliTester extends \Codeception\Actor
{
    use _generated\CliTesterActions;

    public function seeInSupportDir(string $file)
    {
        $this->seeFileFound($file, 'tests/Support');
    }
}

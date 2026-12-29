<?php

declare(strict_types=1);

use Tests\Support\CliTester;

final class RunFromPhpCest
{
    public function runTestFromPhp(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->runShellCommand('php ../run_from_php.php');
        $I->seeInShellOutput('Tests: 1, successful');
    }
}

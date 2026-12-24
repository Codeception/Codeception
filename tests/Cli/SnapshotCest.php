<?php

declare(strict_types=1);

namespace Tests\Cli;

use Tests\Support\CliTester;

final class SnapshotCest
{
    public function _before(CliTester $I): void
    {
        $I->writeProjectFile('tests/Support/Prices.php', '<?php
            namespace Support;
            class Prices extends \Codeception\Snapshot {
                protected function fetchData(): array|string|false { return json_decode(file_get_contents(codecept_root_dir("prices.json")), true); }
            }');
        $I->writeProjectFile('tests/Unit/PricesCest.php', '<?php class PricesCest {
            function compares(\Support\Prices $prices) { $prices->shouldShowDiffOnFail(); $prices->assert(); }
            function comparesText(\Support\Prices $prices) { $prices->shouldSaveAsJson(false); $prices->setSnapshotFileExtension("txt"); $prices->assert(); }
        }');
    }

    public function comparesWithThePreviousRun(CliTester $I): void
    {
        $I->writeProjectFile('prices.json', '{"book": 5}');
        $I->runCodecept('run', 'Unit', 'PricesCest:compares$');
        $I->seeSuccess();
        $I->assertSame(['book' => 5], json_decode($I->grabProjectFile('tests/_data/Support.Prices.json'), true));
        $I->runCodecept('run', 'Unit', 'PricesCest:compares$');
        $I->seeSuccess();

        $I->writeProjectFile('prices.json', '{"book": 6}');
        $I->runCodecept('run', 'Unit', 'PricesCest:compares$');
        $I->seeFailure();
        $I->seeInOutput("+    'book' => 6");

        $I->willType('y');
        $I->runCodecept('run', 'Unit', 'PricesCest:compares$', '--debug');
        $I->seeSuccess();
        $I->runCodecept('run', 'Unit', 'PricesCest:compares$');
        $I->seeSuccess();
    }

    public function storesOtherFormats(CliTester $I): void
    {
        $I->writeProjectFile('prices.json', '"<b>5</b>"');
        $I->runCodecept('run', 'Unit', 'PricesCest:comparesText');
        $I->seeSuccess();
        $I->assertSame('<b>5</b>', $I->grabProjectFile('tests/_data/Support.Prices.txt'));
        $I->writeProjectFile('prices.json', '"<b>6</b>"');
        $I->runCodecept('run', 'Unit', 'PricesCest:comparesText');
        $I->seeFailure();
    }

    public function asksUnlessTheSnapshotDecides(CliTester $I): void
    {
        $I->writeProjectFile('tests/Support/Prices.php', '<?php namespace Support; class Prices extends \Codeception\Snapshot { protected function fetchData(): array|string|false { return [file_get_contents(codecept_root_dir("price"))]; } }');
        $I->writeProjectFile('tests/Unit/PricesCest.php', '<?php class PricesCest { function compares(\Support\Prices $prices) { $prices->assert(); } function keeps(\Support\Prices $prices) { $prices->shouldRefreshSnapshot(false); $prices->assert(); } }');
        $I->writeProjectFile('price', '5');
        $I->runCodecept('run', 'Unit', 'PricesCest:compares');
        $I->writeProjectFile('price', '6');
        $I->runCodecept('run', 'Unit', 'PricesCest:compares', '--debug');
        $I->seeFailure();
        $I->willType('y');
        $I->runCodecept('run', 'Unit', 'PricesCest:keeps', '--debug');
        $I->seeFailure();
        $I->willType('y');
        $I->runCodecept('run', 'Unit', 'PricesCest:compares', '--debug');
        $I->seeSuccess();
        $I->seeInOutput("  Snapshot assertion failed\n");
        $I->seeInOutput("  Snapshot data updated\n");
    }
}

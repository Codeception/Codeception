<?php

use Codeception\Attribute\Before;
use Support\StepsTester;

class DecoratorsCest
{
    private int $prepared = 0;

    protected function prepare(): void
    {
        $this->prepared++;
    }

    #[Before('prepare')]
    public function triesAndRetries(StepsTester $I): void
    {
        $I->assertSame(1, $this->prepared);
        $I->assertFalse($I->tryToSeeTitle('Other'));
        $I->assertTrue($I->tryToSeeTitle('Home'));
        $I->retry(3, 1);
        $I->assertSame(3, $I->retryClickSlowButton(3));
    }

    public function carriesOnAfterFailures(StepsTester $I): void
    {
        $I->canSeeTitle('First');
        $I->canSeeTitle('Second');
        $I->assertTrue(true);
    }
}

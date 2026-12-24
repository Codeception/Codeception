<?php

use Support\WebTester;

class HomeCest
{
    public function showsTheAnswer(WebTester $I): void
    {
        $I->amOnPage('/');
        $I->see('42');
    }
}

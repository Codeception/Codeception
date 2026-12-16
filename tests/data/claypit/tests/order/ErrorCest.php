<?php

use Codeception\Attribute\After;
use Codeception\Attribute\Before;

class ErrorCest
{
    protected function a($I)
    {
        $I->appendToFile('a');
    }

    protected function b($I)
    {
        $I->appendToFile('b');
    }

    #[Before('a')]
    #[After('b')]
    public function useVariousWrappersForOrder(OrderGuy $I)
    {
        $I->appendToFile('%');
        throw new Error('Ups');
    }

    protected function _failed(OrderGuy $I)
    {
        $I->appendToFile('F');
    }

    protected function _after(OrderGuy $I)
    {
        $I->appendToFile('S');
    }
}

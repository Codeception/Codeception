<?php

namespace Support;

use Codeception\Attribute\Given;

class Shortcut
{
    public function __construct(private FeatureTester $I)
    {
    }

    #[Given('I have product with :price price in my cart')]
    public function haveFreeProduct(string $price): void
    {
        $this->I->haveProduct('0');
    }
}

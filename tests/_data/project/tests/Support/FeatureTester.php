<?php

namespace Support;

use Behat\Gherkin\Node\TableNode;
use Codeception\Attribute\Given;
use Codeception\Attribute\Then;
use Codeception\Attribute\When;

class FeatureTester extends \Codeception\Actor
{
    use _generated\FeatureTesterActions;

    private float $total = 0;

    #[Given('I have product with :price price in my cart')]
    public function haveProduct(string $price): void
    {
        $this->total += (float) $price;
    }

    #[Given('I have products in my cart')]
    public function haveProducts(TableNode $products): void
    {
        foreach ($products->getHash() as $product) {
            $this->haveProduct($product['price']);
        }
    }

    #[When('/^I (?:go|proceed) to the "(\w+)"$/')]
    public function goTo(string $place): void
    {
    }

    #[When('my discount is :percent percent')]
    public function discount(string $percent): void
    {
        $this->total *= 1 - $percent / 100;
    }

    #[Then('my order amount is :amount')]
    public function seeAmount(string $amount): void
    {
        $this->assertEqualsWithDelta((float) $amount, $this->total, 0.001);
    }
}

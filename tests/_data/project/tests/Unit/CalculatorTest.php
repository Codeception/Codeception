<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class CalculatorTest extends \Codeception\Test\Unit
{
    #[Test]
    #[DataProvider('sums')]
    public function adds(int $a, int $b, int $sum): void
    {
        $this->tester->assertSame($sum, new Calculator()->add($a, $b));
    }

    public static function sums(): array
    {
        return [[1, 2, 3], [0, 0, 0], 'large' => [1000, 1000, 2000]];
    }
}

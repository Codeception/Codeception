<?php

declare(strict_types=1);

namespace Codeception\Command\Shared;

use Codeception\Lib\Console\Output;
use Symfony\Component\Console\Output\OutputInterface;

trait StyleTrait
{
    public function addStyles(OutputInterface $output): void
    {
        foreach (Output::styles() as $name => $style) {
            $output->getFormatter()->setStyle($name, $style);
        }
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Command\Shared;

use Symfony\Component\Console\Formatter\OutputFormatterStyle;
use Symfony\Component\Console\Output\OutputInterface;

trait StyleTrait
{
    public function addStyles(OutputInterface $output): void
    {
        $output->getFormatter()->setStyle('bold', new OutputFormatterStyle(null, null, ['bold']));
        foreach (['notice' => ['yellow', null], 'success' => ['black', 'green'], 'warning' => ['black', 'yellow'], 'error' => ['white', 'red'], 'ok' => ['green', null], 'debug' => ['cyan', null]] as $name => [$text, $background]) {
            $output->getFormatter()->setStyle($name, new OutputFormatterStyle($text, $background));
        }
    }
}

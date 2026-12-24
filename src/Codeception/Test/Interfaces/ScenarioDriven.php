<?php

declare(strict_types=1);

namespace Codeception\Test\Interfaces;

use Codeception\Scenario;

interface ScenarioDriven
{
    public function getScenario(): Scenario;

    public function getSourceCode(): string;
}

<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Internal\Files;
use Codeception\Lib\Parser;
use Codeception\Scenario;
use Codeception\Test\Interfaces\ScenarioDriven;

abstract class ScenarioTest extends Test implements ScenarioDriven
{
    private ?Scenario $scenario = null;

    public function getScenario(): Scenario
    {
        return $this->scenario ??= new Scenario($this);
    }

    public function createActor(?string $class = null): ?object
    {
        $metadata = $this->getMetadata();
        $class ??= $metadata->getCurrent('actor');
        $di = $metadata->getDi();
        $di->set($this->getScenario());
        return $class ? $di->instantiate($class) : null;
    }

    public function getFeature(): string
    {
        return $this->getMetadata()->getFeature();
    }

    public function __clone()
    {
        parent::__clone();
        $this->scenario = null;
    }

    public function getScenarioText(string $format = 'text'): string
    {
        $scenario = new Scenario(clone $this);
        $this->addStepsTo($scenario);
        return $format === 'html' ? $scenario->getHtml() : $scenario->getText();
    }

    protected function addStepsTo(Scenario $scenario): void
    {
        new Parser($scenario, clone $this->getMetadata())->parseSteps($this->getSourceCode());
    }

    public function getSourceCode(): string
    {
        return Files::read($this->getFileName());
    }
}

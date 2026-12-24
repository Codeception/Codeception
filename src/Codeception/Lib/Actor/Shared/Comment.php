<?php

declare(strict_types=1);

namespace Codeception\Lib\Actor\Shared;

use Codeception\Scenario;

trait Comment
{
    abstract protected function getScenario(): Scenario;

    public function am(string $role): self
    {
        return $this->comment((preg_match('~^[aeiou]~i', $role) ? 'As an ' : 'As a ') . $role);
    }

    public function lookForwardTo(string $achieveValue): self
    {
        return $this->comment("So that I $achieveValue");
    }

    public function amGoingTo(string $argumentation): self
    {
        return $this->comment("I am going to $argumentation");
    }

    public function expect(string $prediction): self
    {
        return $this->comment("I expect $prediction");
    }

    public function expectTo(string $prediction): self
    {
        return $this->comment("I expect to $prediction");
    }

    public function comment(string $description): self
    {
        $this->getScenario()->comment($description);
        return $this;
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Lib\Actor\Shared;

use Codeception\Scenario;

trait Comment
{
    abstract protected function getScenario(): Scenario;

    /**
     * @return static
     */
    public function am(string $role): self
    {
        return $this->comment((preg_match('~^[aeiou]~i', $role) ? 'As an ' : 'As a ') . $role);
    }

    /**
     * @return static
     */
    public function lookForwardTo(string $achieveValue): self
    {
        return $this->comment("So that I $achieveValue");
    }

    /**
     * @return static
     */
    public function amGoingTo(string $argumentation): self
    {
        return $this->comment("I am going to $argumentation");
    }

    /**
     * @return static
     */
    public function expect(string $prediction): self
    {
        return $this->comment("I expect $prediction");
    }

    /**
     * @return static
     */
    public function expectTo(string $prediction): self
    {
        return $this->comment("I expect to $prediction");
    }

    /**
     * @return static
     */
    public function comment(string $description): self
    {
        $this->getScenario()->comment($description);
        return $this;
    }
}

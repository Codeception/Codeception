<?php

declare(strict_types=1);

namespace Codeception\Util;

use Codeception\Step\Action;

class ActionSequence implements \Stringable
{
    /** @var Action[] */
    protected array $actions = [];

    public static function build(): static
    {
        return new static();
    }

    public function __call(string $action, array $arguments): static
    {
        $this->actions[] = new Action($action, $arguments);
        return $this;
    }

    /** @param array<string, mixed>|list<array<string, mixed>> $actions */
    public function fromArray(array $actions): static
    {
        foreach ($actions as $action => $arguments) {
            if (is_int($action)) {
                [$action, $arguments] = [key($arguments), current($arguments)];
            }
            $this->__call($action, is_array($arguments) ? $arguments : [$arguments]);
        }
        return $this;
    }

    /** @return Action[] */
    public function toArray(): array
    {
        return $this->actions;
    }

    /** @return Action[] */
    public function getActions(): array
    {
        return $this->actions;
    }

    public function __toString(): string
    {
        return implode(', ', array_map(static fn(Action $step) => "{$step->getAction()}: " . strtr($step->getArgumentsAsString(), '"', "'"), $this->actions));
    }

    public function run(object $context): void
    {
        foreach ($this->actions as $step) {
            codecept_debug('- ' . $step);
            try {
                $context->{$step->getAction()}(...$step->getArguments());
            } catch (\Exception $e) {
                new \ReflectionProperty(\Exception::class, 'message')->setValue($e, "{$e->getMessage()}\nat $step");
                throw $e;
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Step;

use Codeception\Step;

class Meta extends Step
{
    public function __construct(string $action, array $arguments = [], private readonly string $subject = '', private readonly bool $isSentence = false)
    {
        parent::__construct($action, $arguments);
    }

    public function run(?\Codeception\Lib\ModuleContainer $container = null)
    {
    }

    public function isSentence(): bool
    {
        return $this->isSentence;
    }

    public function getHumanizedAction(): string
    {
        return $this->isSentence() ? $this->action : parent::getHumanizedAction();
    }

    public function getPrefix(): string
    {
        return match (true) {
            $this->isSentence() => $this->subject === '' ? '' : "$this->subject ",
            $this->subject === '' => 'I ',
            default => "$this->subject: ",
        };
    }

    public function toString(int $maxLength): string
    {
        return $this->isSentence() ? $this->action : parent::toString($maxLength);
    }

    public function getSentence(): string
    {
        return $this->isSentence() ? $this->getPrefix() . $this->action : parent::getSentence();
    }

    public function getHtml(): string
    {
        return $this->isSentence() ? htmlspecialchars($this->getSentence()) : parent::getHtml();
    }

    public function getPhpCode(int $maxLength): string
    {
        return $this->isSentence() ? $this->getSentence() : parent::getPhpCode($maxLength);
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Step;

use Codeception\Lib\ModuleContainer;
use Codeception\Step;

class Comment extends Step
{
    public function run(?ModuleContainer $container = null)
    {
    }

    public function getPrefix(): string
    {
        return '';
    }

    public function toString(int $maxLength): string
    {
        return $this->action;
    }

    public function getHtml(): string
    {
        return htmlspecialchars($this->action);
    }

    public function getPhpCode(int $maxLength): string
    {
        return "// $this->action";
    }
}

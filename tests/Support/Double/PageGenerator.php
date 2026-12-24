<?php

declare(strict_types=1);

namespace Tests\Support\Double;

use Codeception\Lib\Generator\Shared\Classname;

final class PageGenerator
{
    use Classname;

    public function __construct(private readonly string $name, private readonly ?array $settings = null)
    {
    }

    public function produce(): string
    {
        return $this->supportNamespace() . $this->removeSuffix($this->name, 'Page') . 'Page';
    }
}

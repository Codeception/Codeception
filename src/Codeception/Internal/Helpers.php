<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Symfony\Component\Console\Helper\DebugFormatterHelper;
use Symfony\Component\Console\Helper\FormatterHelper;
use Symfony\Component\Console\Helper\HelperInterface;
use Symfony\Component\Console\Helper\HelperSet;
use Symfony\Component\Console\Helper\ProcessHelper;
use Symfony\Component\Console\Helper\QuestionHelper;

final class Helpers extends HelperSet
{
    public const array DEFAULTS = [
        'formatter' => FormatterHelper::class,
        'debug_formatter' => DebugFormatterHelper::class,
        'process' => ProcessHelper::class,
        'question' => QuestionHelper::class,
    ];

    private bool $skipsDefaults = false;

    public function skipDefaultsOnce(): void
    {
        $this->skipsDefaults = true;
    }

    public function getIterator(): \Traversable
    {
        if (!$this->skipsDefaults) {
            array_map($this->get(...), array_keys(self::DEFAULTS));
        }
        $this->skipsDefaults = false;
        return parent::getIterator();
    }

    public function has(string $name): bool
    {
        return isset(self::DEFAULTS[$name]) || parent::has($name);
    }

    public function get(string $name): HelperInterface
    {
        if (isset(self::DEFAULTS[$name]) && !parent::has($name)) {
            $this->set(new (self::DEFAULTS[$name])());
        }
        return parent::get($name);
    }
}

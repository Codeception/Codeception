<?php

declare(strict_types=1);

namespace Codeception\Extension;

use Codeception\Event\SuiteEvent;
use Codeception\Events;
use Codeception\Exception\ModuleRequireException;
use Codeception\Lib\ModuleContainer;
use Codeception\Module;

trait SuiteInitSubscriberTrait
{
    /** @var array<string, Module> */
    private array $modules = [];

    public static function getSubscribedEvents(): array
    {
        $events = property_exists(static::class, 'events') ? static::$events : [];
        $own = $events[Events::SUITE_INIT] ?? [];
        $listeners = [['receiveModuleContainer', PHP_INT_MAX], ...$own ? (is_array($own) && is_array($own[0]) ? $own : [(array) $own]) : []];
        return [Events::SUITE_INIT => $listeners] + $events;
    }

    public function receiveModuleContainer(SuiteEvent $event): void
    {
        $this->modules = $event->getSuite()->getModules();
    }

    public function hasModule(string $name): bool
    {
        return isset($this->modules[ModuleContainer::shortName($name)]);
    }

    /** @return string[] */
    public function getCurrentModuleNames(): array
    {
        return array_keys($this->modules);
    }

    public function getModule(string $name): Module
    {
        return $this->modules[ModuleContainer::shortName($name)] ?? throw new ModuleRequireException($name, 'module is not enabled');
    }
}

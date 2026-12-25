<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Exception\InjectionException;
use Codeception\Lib\Di;
use Codeception\Lib\ModuleContainer;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class Metadata
{
    private string $name = '';

    private string $filename = '';

    private string $feature = '';

    private int|string|null $index = null;

    /** @var array<string, list<mixed>> */
    private array $params = ['group' => [], 'env' => [], 'depends' => []];

    private array $current = [];

    private array $services = [];

    private bool $sharesDi = false;

    /** @var array<string, mixed> */
    private array $reports = [];

    /** @var \Throwable[] */
    public private(set) array $softFailures = [];

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getFilename(): string
    {
        return $this->filename;
    }

    public function setFilename(string $filename): void
    {
        $this->filename = $filename;
    }

    public function getFeature(): string
    {
        return $this->feature;
    }

    public function setFeature(string $feature): void
    {
        $this->feature = $feature;
    }

    public function getIndex(): int|string|null
    {
        return $this->index;
    }

    public function setIndex(int|string|null $index): void
    {
        $this->index = $index;
    }

    public function getParam(?string $key = null): mixed
    {
        return $key === null ? $this->params : $this->params[strtolower($key)] ?? null;
    }

    /** @param array<string, list<mixed>> $params */
    public function setParams(array $params): void
    {
        if ($params) {
            $this->params = array_merge_recursive($this->params, array_map(static fn(mixed $values) => (array) $values, array_change_key_case($params)));
        }
    }

    public function getGroups(): array
    {
        return $this->params['group'] ? array_values(array_unique($this->params['group'])) : [];
    }

    public function setGroups(array $groups): void
    {
        if ($groups !== $this->params['group']) {
            $this->params['group'] = array_values(array_unique([...$this->getGroups(), ...$groups]));
        }
    }

    /** @return string[] */
    public function getEnv(): array
    {
        return $this->params['env'];
    }

    public function getDependencies(): array
    {
        return $this->params['depends'];
    }

    public function getSkip(): ?string
    {
        return isset($this->params['skip']) ? (string) (end($this->params['skip']) ?: '') : null;
    }

    public function setSkip(string $reason): void
    {
        $this->params['skip'] = [$reason];
    }

    public function getIncomplete(): ?string
    {
        return isset($this->params['incomplete']) ? (string) (end($this->params['incomplete']) ?: '') : null;
    }

    public function setIncomplete(string $reason): void
    {
        $this->params['incomplete'] = [$reason];
    }

    public function isBlocked(): bool
    {
        return isset($this->params['skip']) || isset($this->params['incomplete']);
    }

    public function getCurrent(?string $key = null): mixed
    {
        return $key === null ? $this->current : $this->current[$key] ?? ($key === 'name' ? $this->getName() : null);
    }

    public function setCurrent(array $current): void
    {
        $this->current = $this->current ? $current + $this->current : $current;
    }

    public function hasService(string $name): bool
    {
        return isset($this->services[$name]);
    }

    public function getService(string $name): object
    {
        return $this->service($name);
    }

    public function getDi(): Di
    {
        return $this->service('di');
    }

    public function getDispatcher(): EventDispatcherInterface
    {
        return $this->service('dispatcher');
    }

    public function getModuleContainer(): ModuleContainer
    {
        return $this->service('modules');
    }

    /**
     * @internal
     * @return array{dispatcher: ?EventDispatcherInterface, modules: ?ModuleContainer}
     */
    public function servicesOfSteps(): array
    {
        return ['dispatcher' => $this->services['dispatcher'] ?? null, 'modules' => $this->services['modules'] ?? null];
    }

    private function service(string $name): mixed
    {
        if ($this->sharesDi && $name === 'di') {
            $this->sharesDi = false;
            $this->services['di'] = clone $this->services['di'];
        }
        return $this->services[$name] ?? throw new InjectionException("Service $name is not defined and can't be accessed from a test");
    }

    public function setServices(array $services): void
    {
        $this->services = $services;
        $this->sharesDi = false;
    }

    /** @internal */
    public function shareServices(array $services): void
    {
        $this->services = $services;
        $this->sharesDi = isset($services['di']);
    }

    public function addReport(string $type, mixed $report): void
    {
        $this->reports[$type] = $report;
    }

    public function getReports(): array
    {
        return $this->reports;
    }

    public function addSoftFailure(\Throwable $failure): void
    {
        $this->softFailures[] = $failure;
    }

    public function __clone()
    {
        $this->reports = $this->softFailures = [];
    }
}

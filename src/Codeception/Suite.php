<?php

declare(strict_types=1);

namespace Codeception;

use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class Suite
{
    /** @var TestInterface[] */
    private array $tests = [];

    /** @var array<string, Module> */
    private array $modules = [];

    private string $name = '';

    private string $baseName = '';

    private bool $backupsGlobals = false;

    public function __construct(protected EventDispatcherInterface $dispatcher)
    {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getBaseName(): string
    {
        return $this->baseName;
    }

    public function setBaseName(string $baseName): void
    {
        $this->baseName = $baseName;
    }

    /** @return array<string, Module> */
    public function getModules(): array
    {
        return $this->modules;
    }

    public function setModules(array $modules): void
    {
        $this->modules = $modules;
    }

    /** @return TestInterface[] */
    public function getTests(): array
    {
        return $this->tests;
    }

    /** @param TestInterface[] $tests */
    public function setTests(array $tests): void
    {
        $this->tests = $tests;
    }

    public function backupGlobals(bool $enabled): void
    {
        $this->backupsGlobals = $enabled;
    }

    public function backupsGlobals(): bool
    {
        return $this->backupsGlobals;
    }

    public function getTestCount(): int
    {
        return count($this->tests);
    }
}

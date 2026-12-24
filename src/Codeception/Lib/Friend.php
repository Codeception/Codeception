<?php

declare(strict_types=1);

namespace Codeception\Lib;

use Codeception\Actor;
use Codeception\Exception\TestRuntimeException;
use Codeception\Internal\RemoteCoverage;
use Codeception\Lib\Interfaces\MultiSession;

class Friend
{
    /** @var array<int, mixed> */
    private array $sessions = [];

    /** @var MultiSession[] */
    private readonly array $modules;

    public function __construct(private readonly string $name, private readonly Actor $actor, array $modules = [], bool $isDry = false)
    {
        $this->modules = array_values(array_filter($modules, static fn(object $module) => $module instanceof MultiSession));
        $this->modules || $isDry || throw new TestRuntimeException("No multisession modules used. Can't instantiate friend");
    }

    private function open(): void
    {
        if ($this->sessions) {
            $this->load($this->sessions);
            return;
        }
        foreach ($this->modules as $module) {
            $module->_initializeSession();
        }
        RemoteCoverage::followSession();
    }

    private function backup(): array
    {
        return array_map(static fn(MultiSession $module) => $module->_backupSession(), $this->modules);
    }

    private function load(array $sessions): void
    {
        foreach ($this->modules as $i => $module) {
            $module->_loadSession($sessions[$i]);
        }
    }

    public function does(callable $closure): mixed
    {
        $this->actor->comment("$this->name does");
        $originals = $this->backup();
        $this->open();
        // a failure leaves the session open, as modules save its page and close it
        $this->sessions = $this->backup();
        $result = $closure($this->actor);
        $this->sessions = $this->backup();
        $this->load($originals);
        $this->actor->comment("$this->name finished");
        return $result;
    }

    public function isGoingTo(string $argumentation): void
    {
        $this->actor->amGoingTo($argumentation);
    }

    public function expects(string $prediction): void
    {
        $this->actor->expect($prediction);
    }

    public function expectsTo(string $prediction): void
    {
        $this->actor->expectTo($prediction);
    }

    public function leave(): void
    {
        foreach ($this->modules as $i => $module) {
            if (isset($this->sessions[$i])) {
                $module->_closeSession($this->sessions[$i]);
            }
        }
        $this->sessions = [];
    }
}

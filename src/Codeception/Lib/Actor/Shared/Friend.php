<?php

declare(strict_types=1);

namespace Codeception\Lib\Actor\Shared;

use Codeception\Internal\DryModules;
use Codeception\Lib\Friend as FriendActor;

trait Friend
{
    /** @var array<string, FriendActor> */
    protected array $friends = [];

    /** @param class-string|null $actorClass */
    public function haveFriend(string $name, ?string $actorClass = null): FriendActor
    {
        $modules = $this->scenario->getMetadata()->getService('modules');
        return $this->friends[$name] ??= new FriendActor(
            $name,
            $actorClass ? new $actorClass($this->scenario) : $this,
            $modules->all(),
            $modules instanceof DryModules,
        );
    }
}

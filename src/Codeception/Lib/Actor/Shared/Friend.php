<?php

declare(strict_types=1);

namespace Codeception\Lib\Actor\Shared;

use Codeception\Actor;
use Codeception\Exception\TestRuntimeException;
use Codeception\Internal\DryModules;
use Codeception\Lib\Friend as FriendActor;

trait Friend
{
    /** @var array<string, FriendActor> */
    protected array $friends = [];

    /** @param class-string|null $actorClass */
    public function haveFriend(string $name, ?string $actorClass = null): FriendActor
    {
        $actorClass && !is_subclass_of($actorClass, Actor::class) && throw new TestRuntimeException("Can't instantiate friend, $actorClass is not an actor");
        $modules = $this->scenario->getMetadata()->getModuleContainer();
        return $this->friends[$name] ??= new FriendActor(
            $name,
            $actorClass ? new $actorClass($this->scenario) : $this,
            $modules->all(),
            $modules instanceof DryModules,
        );
    }
}

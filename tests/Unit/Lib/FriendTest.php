<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use Codeception\Actor;
use Codeception\Exception\TestRuntimeException;
use Codeception\Lib\Friend;
use Codeception\Lib\Interfaces\MultiSession;
use Codeception\Module;
use Codeception\Step;
use Codeception\Test\Cept;
use Tests\Support\UnitTestCase;

final class FriendTest extends UnitTestCase
{
    public function testHasASessionOfItsOwn(): void
    {
        $scenario = new Cept('Chat', __FILE__)->getScenario();
        $actor = new class ($scenario) extends Actor {
        };
        $browser = new SessionModule(self::container());
        $browser->session = 'mine';
        $friend = new Friend('nick', $actor, [$browser, new class () {
        }]);
        self::assertSame('mine', $browser->session);
        $seen = $friend->does(static function ($I) use ($actor, $browser): string {
            self::assertSame($actor, $I);
            $seen = $browser->session;
            $browser->session = 'changed';
            return $seen;
        });
        self::assertSame(['new', 'mine'], [$seen, $browser->session]);
        try {
            $friend->does(static fn() => throw new \LogicException($browser->session));
            self::fail('The failure should stop the test');
        } catch (\LogicException $e) {
            self::assertSame(['changed', 'changed'], [$e->getMessage(), $browser->session], 'The session is needed to save its page');
        }
        $browser->session = 'mine';
        $friend->isGoingTo('leave');
        $friend->expects('nothing');
        $friend->expectsTo('return');
        self::assertSame(['nick does', 'nick finished', 'nick does', 'I am going to leave', 'I expect nothing', 'I expect to return'], array_map(static fn(Step $step) => $step->getSentence(), $scenario->getSteps()));
        $friend->leave();
        $friend->leave();
        self::assertSame(['changed'], $browser->closed);
    }

    public function testNeedsSessions(): void
    {
        $this->expectException(TestRuntimeException::class);
        new Friend('nick', $this->createStub(Actor::class), []);
    }
}

final class SessionModule extends Module implements MultiSession
{
    public ?string $session = null;

    /** @var string[] */
    public array $closed = [];

    public function _initializeSession(): void
    {
        $this->session = 'new';
    }

    public function _loadSession($session): void
    {
        $this->session = $session;
    }

    public function _backupSession(): ?string
    {
        return $this->session;
    }

    public function _closeSession($session = null): void
    {
        $this->closed[] = $session;
    }

    public function _getName(): string
    {
        return 'Session';
    }
}

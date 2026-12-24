<?php

declare(strict_types=1);

namespace Codeception;

abstract class GroupObject extends Extension
{
    /** @var string name of the group */
    public static $group = '';

    public function _before(Event\TestEvent $e)
    {
    }

    public function _after(Event\TestEvent $e)
    {
    }

    public function _fail(Event\FailEvent $e)
    {
    }

    public static function getSubscribedEvents(): array
    {
        $group = static::$group;
        return parent::getSubscribedEvents() + [
            Events::TEST_BEFORE . ".$group" => '_before',
            Events::TEST_AFTER . ".$group" => '_after',
            Events::TEST_FAIL . ".$group" => '_fail',
        ];
    }
}

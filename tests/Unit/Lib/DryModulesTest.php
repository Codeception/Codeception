<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use Codeception\Internal\DryModules;
use Codeception\Module;
use Codeception\Step\Action;
use Tests\Support\UnitTestCase;

final class DryModulesTest extends UnitTestCase
{
    public function testReturnsWhatTheModuleDeclares(): void
    {
        $container = self::container();
        $container->create('\\' . FluentModule::class);
        $modules = new DryModules($container);
        foreach (['name' => '', 'itself' => FluentModule::class, 'above' => Module::class, 'nothing' => null] as $action => $expected) {
            $result = new Action($action)->run($modules);
            is_object($result) ? self::assertInstanceOf($expected, $result) : self::assertSame($expected, $result);
        }
    }

    public function testTellsWhichActionIsUnknown(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Action 'fly' can't be called, no enabled module provides it");
        new Action('fly')->run(new DryModules(self::container()));
    }
}

class FluentModule extends Module
{
    public function name(): string
    {
        return 'fluent';
    }

    public function itself(): self
    {
        return $this;
    }

    public function above(): parent
    {
        return $this;
    }

    public function nothing(): void
    {
    }
}

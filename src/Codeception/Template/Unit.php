<?php

declare(strict_types=1);

namespace Codeception\Template;

class Unit extends SingleSuite
{
    public function setup()
    {
        $directory = $this->askForDirectory();
        $this->say("A UnitTester actor lets unit tests use modules of Codeception, such as Db or the one of a framework");
        $hasActor = $this->ask('Do you wish to create a UnitTester actor?', false);
        $hasActor && $this->addModulesToComposer(['Asserts']);
        $modules = "modules:\n    enabled:\n        # add more modules here\n        - Asserts\n";
        $this->createSuite($directory, 'Unit', ($hasActor ? $modules : '') . "---\nsettings:\n    shuffle: true\n", $hasActor);
        $hasActor && $this->say('Tests that extend Codeception\Test\Unit call the actions of modules: <bold>$this->tester->seeInDatabase(...)</bold>');
        $this->finish('Create a test: <comment>codecept generate:test Unit Example' . ($this->workDir === '.' ? '' : " -c $this->workDir") . '</comment>');
    }
}

<?php

declare(strict_types=1);

use Codeception\Stub;

class ModuleTest extends \Codeception\PHPUnit\TestCase
{
    public function testRequirements()
    {
        $module = Stub::make('ModuleStub');
        try {
            $module->_setConfig([]);
        } catch (\Exception $exception) {
            $this->assertStringContainsString('"error"', $exception->getMessage());
            $this->assertStringContainsString('no\such\class', $exception->getMessage());
            $this->assertStringContainsString('composer', $exception->getMessage());
            $this->assertStringNotContainsString('installed', $exception->getMessage());
            return;
        }

        $this->fail('no exception thrown');
    }

    public function testDebugSectionDoesNotEscapeUnicode()
    {
        $module = new DebugModuleStub(Stub::make(\Codeception\Lib\ModuleContainer::class));
        $module->printSection('Parameters', ['username' => 'Юзер кирилицей', 'path' => 'a/b']);

        $this->assertSame('[Parameters] {"username":"Юзер кирилицей","path":"a/b"}', $module->lastMessage);
    }
}

class DebugModuleStub extends \Codeception\Module
{
    public mixed $lastMessage = null;

    public function printSection(string $title, mixed $msg): void
    {
        $this->debugSection($title, $msg);
    }

    protected function debug(mixed $message): void
    {
        $this->lastMessage = $message;
    }
}

class ModuleStub extends \Codeception\Module implements \Codeception\Lib\Interfaces\RequiresPackage
{
    /**
     * @return array<string, string>
     */
    public function _requires(): array
    {
        return ['no\such\class' => '"error"', \Codeception\Module::class => '"installed"'];
    }
}

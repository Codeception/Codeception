<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Configuration;
use Codeception\Module;
use Codeception\PHPUnit\TestCase;
use Codeception\Scenario;
use Codeception\TestInterface;
use Codeception\Util\Debug;

#[\AllowDynamicProperties]
class Unit extends TestCase implements TestInterface
{
    use Feature\Stub;

    private ?Metadata $metadata = null;

    private ?Scenario $scenario = null;

    public function getMetadata(): Metadata
    {
        return $this->metadata ??= new Metadata();
    }

    public function setMetadata(?Metadata $metadata): void
    {
        $this->metadata = $metadata;
    }

    public function getFileName(): string
    {
        return $this->getMetadata()->getFilename();
    }

    public function getSignature(): string
    {
        return $this->name();
    }

    public function getReportFields(): array
    {
        return ['name' => $this->name(), 'class' => static::class, 'file' => $this->getFileName()];
    }

    public function getScenario(): Scenario
    {
        return $this->scenario ??= new Scenario($this);
    }

    protected function _setUp()
    {
        $metadata = $this->getMetadata();
        if ($di = $metadata->getService('di', false)) {
            $actor = $metadata->getCurrent('actor');
            if ($actor) {
                $I = new $actor($this->getScenario());
                $di->set($I);
                $di->injectDependencies($I);
                preg_match('~(\w*?([A-Z][a-z\d]*)?)$~', $actor, $match);
                $names = array_map(lcfirst(...), [(string) Configuration::config()['actor_suffix'], 'tester', $match[1], $match[2] ?? '']);
                $this->{array_find($names, fn(string $name) => $name !== '' && property_exists($this, $name)) ?? ($names[0] ?: 'tester')} = $I;
            }
            $di->set($this->getScenario());
            $di->injectDependencies($this);
        }
        $this->_before();
    }

    protected function _tearDown()
    {
        $this->_after();
    }

    protected function _before()
    {
    }

    protected function _after()
    {
    }

    public function getModule(string $module): Module
    {
        return $this->getMetadata()->getService('modules')->getModule($module);
    }

    public function pause(array $vars = []): void
    {
        Debug::pause($vars, $this);
    }

    public function getCurrent(?string $current): mixed
    {
        return $this->getMetadata()->getCurrent($current);
    }

    public function __clone()
    {
        $this->metadata = $this->metadata ? clone $this->metadata : null;
        $this->scenario = null;
    }
}

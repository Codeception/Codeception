<?php

declare(strict_types=1);

namespace Codeception\Test\Loader;

use Codeception\Actor;
use Codeception\Internal\ActorGenerator;
use Codeception\Lib\Parser;
use Codeception\Test\Cest as CestTest;
use Codeception\Test\DataProvider;

class Cest implements LoaderInterface
{
    private array $tests = [];

    public function __construct(private readonly array $settings = [])
    {
    }

    public function getPattern(): string
    {
        return '~Cest\.php$~';
    }

    public function loadTests(string $filename): void
    {
        Parser::load($filename);
        foreach (Parser::getClassesFromFile($filename) as $class) {
            if (!str_ends_with($class, 'Cest') || !class_exists($class) || !($reflection = new \ReflectionClass($class))->isInstantiable()) {
                continue;
            }
            $instance = $reflection->newInstance();
            foreach (get_class_methods($class) as $name) {
                $method = new \ReflectionMethod($class, $name);
                if ($name[0] === '_' || $method->isStatic()) {
                    continue;
                }
                $test = new CestTest($instance, $name, $filename);
                $test->preload();
                $hasData = array_intersect_key($test->getMetadata()->getParam(), ['example' => 1, 'dataprovider' => 1]);
                foreach (($hasData ? DataProvider::getDataForMethod($method, $reflection, $this->actorFor($test)) : null) ?? [null] as $index => $example) {
                    if ($example === null) {
                        $this->tests[] = $test;
                        continue;
                    }
                    $variant = clone $test;
                    $variant->getMetadata()->setIndex($index);
                    $variant->getMetadata()->setCurrent(['example' => (array) $example]);
                    $this->tests[] = $variant;
                }
            }
        }
    }

    private function actorFor(CestTest $test): ?Actor
    {
        $class = $test->getMetadata()->getParam('dataprovider') ? ActorGenerator::actorClass($this->settings) : null;
        return $class && is_subclass_of($class, Actor::class) ? new $class($test->getScenario()) : null;
    }

    public function getTests(): array
    {
        return $this->tests;
    }
}

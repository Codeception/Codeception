<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Exception\ConfigurationException;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final class Extensions
{
    /**
     * @param array{enabled?: list<string|array<string, ?array>>, config?: array<string, array>} $config
     * @param class-string[] $except
     * @return array<class-string, EventSubscriberInterface>
     */
    public static function load(array $config, EventDispatcher $dispatcher, array $options, array $except = []): array
    {
        $extensions = [];
        foreach ($config['enabled'] ?? [] as $entry) {
            [$name, $settings] = is_array($entry) ? [(string) key($entry), current($entry) ?: []] : [$entry, []];
            $class = array_find([$name, 'Codeception\Extension\\' . ucfirst($name)], static fn(string $class) => class_exists($class))
                ?? throw new ConfigurationException("Class `$name` is not defined. Autoload it or include into the bootstrap file");
            $class = new \ReflectionClass($class)->name;
            if (in_array($class, $except, true) || isset($extensions[$class])) {
                continue;
            }
            is_subclass_of($class, EventSubscriberInterface::class) || throw new ConfigurationException("Class $class is not an EventListener. Please create it as Extension or GroupObject.");
            $settings = Config\Merge::deep($settings, $config['config'][$name] ?? $config['config']["\\$name"] ?? $config['config'][$class] ?? []);
            $extensions[$class] = new $class($settings, $options);
            $dispatcher->addSubscriber($extensions[$class]);
        }
        return $extensions;
    }
}

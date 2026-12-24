<?php

declare(strict_types=1);

namespace Codeception\Lib;

use Codeception\Exception\ConfigurationException;
use Codeception\Exception\ModuleConflictException;
use Codeception\Exception\ModuleException;
use Codeception\Exception\ModuleRequireException;
use Codeception\Lib\Interfaces\ConflictsWithModule;
use Codeception\Lib\Interfaces\DependsOnModule;
use Codeception\Lib\Interfaces\PartedModule;
use Codeception\Module;
use Codeception\Util\ReflectionHelper;

class ModuleContainer
{
    public const string MODULE_NAMESPACE = '\\Codeception\\Module\\';

    /** @var array<string, string> */
    public static array $packages = [
        'AMQP' => 'codeception/module-amqp',
        'Apc' => 'codeception/module-apc',
        'Asserts' => 'codeception/module-asserts',
        'Cli' => 'codeception/module-cli',
        'DataFactory' => 'codeception/module-datafactory',
        'Db' => 'codeception/module-db',
        'Doctrine' => 'codeception/module-doctrine',
        'FTP' => 'codeception/module-ftp',
        'Filesystem' => 'codeception/module-filesystem',
        'Laminas' => 'codeception/module-laminas',
        'Laravel' => 'codeception/module-laravel',
        'Lumen' => 'codeception/module-lumen',
        'Memcache' => 'codeception/module-memcache',
        'Mezzio' => 'codeception/module-mezzio',
        'MongoDb' => 'codeception/module-mongodb',
        'Phalcon5' => 'codeception/module-phalcon5',
        'PhpBrowser' => 'codeception/module-phpbrowser',
        'Queue' => 'codeception/module-queue',
        'REST' => 'codeception/module-rest',
        'Redis' => 'codeception/module-redis',
        'SOAP' => 'codeception/module-soap',
        'Sequence' => 'codeception/module-sequence',
        'Symfony' => 'codeception/module-symfony',
        'WebDriver' => 'codeception/module-webdriver',
        'Yii2' => 'codeception/module-yii2',
    ];

    /** @var array<string, Module> */
    private array $modules = [];

    /** @var array<string, string> */
    private array $names = [];

    /** @var array<string, Module> */
    private array $active = [];

    /** @var array<string, string> */
    private array $actions = [];

    /** @var array<string, Module> modules that another one depends on */
    private array $dependencies = [];

    public function __construct(private readonly Di $di, private array $config = [])
    {
        $this->di->set($this);
    }

    public static function shortName(string $class): string
    {
        $class = ltrim($class, '\\');
        $namespace = substr(self::MODULE_NAMESPACE, 1);
        return str_starts_with($class, $namespace) ? substr($class, strlen($namespace)) : $class;
    }

    public static function resolveClass(string $name): string
    {
        foreach ($name[0] === '\\' ? [substr($name, 1)] : [substr(self::MODULE_NAMESPACE, 1) . $name, $name] as $class) {
            if (class_exists($class)) {
                return $class;
            }
        }
        $package = self::$packages[$name] ?? null;
        $hint = $package ? "Install it with: composer require $package --dev" : 'Check that the class is autoloadable';
        throw new ConfigurationException("Module $name could not be found and loaded. $hint");
    }

    public function create(string $name, bool $active = true): Module
    {
        $class = self::resolveClass($name);
        $short = self::shortName($class);
        $settings = $this->settings($name);
        if (!isset($this->modules[$short])) {
            /** @var Module $module */
            $module = new $class($this, $settings || $active ? $settings : null);
            $this->modules[$short] = $module;
            $this->names[$short] = $name;
            $this->di->set($module);
            if ($module instanceof DependsOnModule && $module->_depends()) {
                $this->injectModules($module, (array) ($settings['depends'] ?? []));
            } elseif (!$module instanceof DependsOnModule && method_exists($module, '_inject')) {
                $this->injectObjects($module);
            }
        }
        $module = $this->modules[$short];
        if ($module::class !== $class && $module instanceof Module && self::shortName($module::class) === $short) {
            throw new ConfigurationException("Module $class can't be enabled together with " . $module::class . ', as both have the same name');
        }
        if ($active && !isset($this->active[$short])) {
            $this->active[$short] = $module;
            foreach ($this->actionsOf($module, $module instanceof PartedModule ? $settings['part'] ?? [] : []) as $action => $method) {
                $this->actions[$action] = $short;
            }
        }
        return $module;
    }

    private function injectObjects(Module $module): void
    {
        foreach (new \ReflectionMethod($module, '_inject')->getParameters() as $parameter) {
            $class = ReflectionHelper::getClassFromParameter($parameter);
            if ($class !== null && !$parameter->isOptional() && is_subclass_of($class, Module::class) && !$this->hasModule($class)) {
                $this->create($class, false);
            }
        }
        $this->di->injectDependencies($module);
    }

    /** @param string[] $names */
    private function injectModules(DependsOnModule&Module $module, array $names): void
    {
        method_exists($module, '_inject') || throw new ModuleException($module, 'Module requires method _inject to be defined to accept dependencies');
        $missing = array_slice($module->_depends(), count($names), null, true);
        $method = new \ReflectionMethod($module, '_inject');
        $isOptional = $method->getNumberOfParameters() > count($names) && $method->getNumberOfRequiredParameters() <= count($names);
        if ($missing && !$isOptional) {
            throw new ModuleRequireException($module, 'This module depends on ' . key($missing) . "\n\n \n" . current($missing));
        }
        $this->dependencies += array_intersect_key($this->active, array_flip(array_map(static fn(string $name) => self::shortName(self::resolveClass($name)), $names)));
        $module->_inject(...array_map(fn(string $name) => $this->create($name, false), array_values($names)));
    }

    private function settings(string $name): array
    {
        $config = $this->config['modules']['config'] ?? [];
        $short = self::shortName($name);
        $settings = $config[$name] ?? $config[$short] ?? $config['\\' . $short] ?? [];
        foreach ($this->config['modules']['enabled'] ?? [] as $enabled) {
            if (is_array($enabled) && self::shortName((string) key($enabled)) === $short && is_array(current($enabled))) {
                return \Codeception\Internal\Config\Merge::deep(current($enabled), $settings);
            }
        }
        return $settings;
    }

    public function validateConflicts(): void
    {
        foreach (array_diff_key($this->active, $this->dependencies) as $module) {
            if (!$module instanceof ConflictsWithModule || !($conflict = $module->_conflicts())) {
                continue;
            }
            $conflict = ltrim($conflict, '\\');
            $class = class_exists($conflict) || interface_exists($conflict) ? $conflict : substr(self::MODULE_NAMESPACE, 1) . $conflict;
            foreach (array_diff_key($this->active, $this->dependencies) as $other) {
                if ($other !== $module && $other instanceof $class && !$this->isLimitedToParts($module) && !$this->isLimitedToParts($other)) {
                    throw new ModuleConflictException($module, $other);
                }
            }
        }
    }

    private function isLimitedToParts(Module $module): bool
    {
        $part = $this->settings($module->_getName())['part'] ?? [];
        return $module instanceof PartedModule && !in_array(strtolower(is_array($part) ? (string) reset($part) : $part), ['', 'all'], true);
    }

    /** @return array<string, string> */
    private function actionsOf(Module $module, array|string $parts): array
    {
        $parts = array_map(strtolower(...), (array) $parts);
        $parts = in_array('all', $parts, true) ? [] : $parts;
        $class = $module::class;
        $methods = [];
        foreach (get_class_methods($class) as $method) {
            if ($method[0] !== '_' && !in_array($method, $class::$excludeActions, true)) {
                $methods[$method] = $method;
            }
        }
        $includeInherited = $class::$includeInheritedActions || $class::$onlyActions;
        if ($class::$onlyActions) {
            $methods = array_intersect_key($methods, array_flip($class::$onlyActions));
        }
        if (!$includeInherited || $parts) {
            $methods = array_filter($methods, static function (string $method) use ($class, $parts, $includeInherited): bool {
                $reflection = new \ReflectionMethod($class, $method);
                return ($includeInherited || $reflection->class === $class)
                    && (!$parts || preg_match('~@part\s+(?:' . implode('|', array_map(preg_quote(...), $parts)) . ')\b~i', (string) $reflection->getDocComment()));
            });
        }
        return $methods + ($parts ? array_intersect($class::$aliases, $methods) : $class::$aliases);
    }

    /** @return array<string, string> */
    public function getActions(): array
    {
        return $this->actions;
    }

    /** @return Module|null */
    public function moduleForAction(string $action): ?object
    {
        return $this->modules[$this->actions[$action] ?? ''] ?? null;
    }

    public function hasModule(string $name): bool
    {
        return $this->find($name) !== null;
    }

    public function getModule(string $name): Module
    {
        return $this->find($name) ?? throw new ModuleException(self::class, "Module $name couldn't be connected" . $this->suggest($name));
    }

    private function find(string $name): ?Module
    {
        $short = self::shortName($name);
        $isUnknown = $name === "\\$short" && ($this->names[$short] ?? $name) === $short;
        return $isUnknown ? null : $this->modules[$short] ?? null;
    }

    private function suggest(string $name): string
    {
        $distances = array_map(static fn(string $known) => levenshtein($name, $known), $names = array_keys($this->modules));
        $closest = $distances ? min($distances) : PHP_INT_MAX;
        return $closest <= 5 ? " (did you mean '{$names[array_search($closest, $distances, true)]}'?)" : ', is it enabled in the suite config?';
    }

    /** @return array<string, Module> */
    public function all(): array
    {
        return $this->modules;
    }

    public function mock(string $name, object $module): void
    {
        $this->modules[self::shortName($name)] = $module;
    }
}

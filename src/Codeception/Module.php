<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Exception\ModuleConfigException;
use Codeception\Exception\ModuleException;
use Codeception\Lib\ModuleContainer;
use Codeception\Util\Debug;

/**
 * Basic class for Modules and Helpers.
 * You must extend from it while implementing own helpers.
 *
 * Public methods of this class start with `_` prefix in order to ignore them in actor classes.
 * Module contains **HOOKS** which allow to handle test execution routine.
 *
 */
abstract class Module
{
    use Util\Shared\Asserts;

    /**
     * By setting it to false module won't inherit methods of parent class.
     */
    public static bool $includeInheritedActions = true;

    /**
     * Allows to explicitly set which methods this class has.
     */
    public static array $onlyActions = [];

    /**
     * Allows to explicitly exclude actions from module.
     */
    public static array $excludeActions = [];

    /**
     * Allows to rename actions
     */
    public static array $aliases = [];

    protected array $config = [];

    protected array $requiredFields = [];

    protected ?array $backupConfig = null;

    /**
     * Module constructor.
     *
     * Requires module container (to provide access between modules of suite) and config.
     */
    public function __construct(protected ModuleContainer $moduleContainer, ?array $config = null)
    {
        if ($config !== null) {
            $this->_setConfig($config);
        }
    }

    /**
     * **HOOK** triggered after module is created and configuration is loaded
     */
    public function _initialize()
    {
    }

    /**
     * **HOOK** executed before suite
     */
    public function _beforeSuite(array $settings = [])
    {
    }

    /**
     * **HOOK** executed after suite
     */
    public function _afterSuite()
    {
    }

    /**
     * **HOOK** executed before step
     */
    public function _beforeStep(Step $step)
    {
    }

    /**
     * **HOOK** executed after step
     */
    public function _afterStep(Step $step)
    {
    }

    /**
     * **HOOK** executed before test
     */
    public function _before(TestInterface $test)
    {
    }

    /**
     * **HOOK** executed after test
     */
    public function _after(TestInterface $test)
    {
    }

    /**
     * **HOOK** executed when test fails but before `_after`
     */
    public function _failed(TestInterface $test, \Exception $fail)
    {
    }

    /**
     * HOOK to be executed when config changes with `_reconfigure`.
     */
    protected function onReconfigure()
    {
    }

    /**
     * Allows to define initial module config.
     * Can be used in `_beforeSuite` hook of Helpers or Extensions
     *
     * ```php
     * <?php
     * public function _beforeSuite($settings = []) {
     *     $this->getModule('otherModule')->_setConfig($this->myOtherConfig);
     * }
     * ```
     *
     * @throws ModuleConfigException|ModuleException
     */
    public function _setConfig(array $config): void
    {
        $this->config = array_merge($this->config, $config);
        $this->backupConfig = $this->config;
        $this->validateConfig();
    }

    /**
     * Allows to redefine config for a specific test.
     * Config is restored at the end of a test.
     *
     * ```php
     * <?php
     * // cleanup DB only for specific group of tests
     * public function _before(TestInterface $test) {
     *     if (in_array('cleanup', $test->getMetadata()->getGroups())) {
     *         $this->getModule('Db')->_reconfigure(['cleanup' => true]);
     *     }
     * }
     * ```
     *
     * @throws ModuleConfigException|ModuleException
     */
    public function _reconfigure(array $config): void
    {
        $this->backupConfig ??= $this->config;
        $this->config = array_merge($this->backupConfig, $config);
        $this->validateConfig();
        $this->onReconfigure();
    }

    /**
     * Reverts config changed by `_reconfigure`
     */
    public function _resetConfig(): void
    {
        $this->config = $this->backupConfig ?? $this->config;
    }

    /**
     * Get config values or specific config item.
     *
     * @param string|null $key
     * @return mixed the config item's value or null if it doesn't exist
     */
    public function _getConfig(?string $key = null): mixed
    {
        return $key === null ? $this->config : $this->config[$key] ?? null;
    }

    /**
     * Returns a module name for a Module, a class name for Helper
     */
    public function _getName(): string
    {
        return ModuleContainer::shortName(static::class);
    }

    /**
     * Checks if a module has required fields
     */
    public function _hasRequiredFields(): bool
    {
        return $this->requiredFields !== [];
    }

    /**
     * Validates current config for required fields and required packages.
     *
     * @throws ModuleConfigException|ModuleException
     */
    protected function validateConfig(): void
    {
        if ($missing = array_diff($this->requiredFields, array_keys($this->config))) {
            throw new ModuleConfigException($this, 'Options: ' . implode(', ', $missing) . " are required\nPlease, update the configuration and set all the required fields\n\n");
        }
        if ($this instanceof Lib\Interfaces\RequiresPackage) {
            $missing = array_filter($this->_requires(), static fn(string $class) => !class_exists($class), ARRAY_FILTER_USE_KEY);
            if ($missing) {
                $classes = implode(', ', array_keys($missing));
                $packages = preg_replace('~^"([^"]+)"\s*:\s*"([^"]+)"$~', '"$1:$2"', array_values($missing));
                throw new ModuleException($this, "Missing classes: $classes. Get them with: composer require --dev " . implode(' ', $packages));
            }
        }
    }

    /**
     * Checks that module is enabled.
     */
    protected function hasModule(string $name): bool
    {
        return $this->moduleContainer->hasModule($name);
    }

    /**
     * Get another module by its name:
     *
     * ```php
     * <?php
     * $this->getModule('WebDriver')->_findElements('.items');
     * ```
     *
     * @throws ModuleException
     */
    protected function getModule(string $name): Module
    {
        return $this->moduleContainer->getModule($name);
    }

    /**
     * Get all enabled modules
     */
    protected function getModules(): array
    {
        return $this->moduleContainer->all();
    }

    /**
     * Print debug message to the screen.
     */
    protected function debug(mixed $message): void
    {
        Debug::debug($message);
    }

    /**
     * Print debug message with a title
     */
    protected function debugSection(string $title, mixed $msg): void
    {
        if (is_array($msg) || is_object($msg)) {
            $msg = json_encode($msg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        $this->debug("[$title] $msg");
    }

    /**
     * Shortens text message to a given number of chars
     */
    protected function shortenMessage(string $message, int $chars = 150): string
    {
        return mb_substr($message, 0, $chars, 'utf-8');
    }

    protected function scalarizeArray(array $array): array
    {
        array_walk_recursive($array, static function (&$value): void {
            $value = $value === null || is_scalar($value) ? $value : (string) $value;
        });
        return $array;
    }
}

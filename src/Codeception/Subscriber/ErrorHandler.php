<?php

declare(strict_types=1);

namespace Codeception\Subscriber;

use Codeception\Event\SuiteEvent;
use Codeception\Events;
use Codeception\Exception;
use Codeception\Internal\PhpUnit;
use Codeception\Lib\Notification;
use Symfony\Bridge\PhpUnit\DeprecationErrorHandler;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class ErrorHandler implements EventSubscriberInterface
{
    private bool $throwDeprecations = false;

    private int $level = E_ALL & ~E_DEPRECATED;

    private ?int $previousLevel = null;

    private ?\Closure $bridge = null;

    public static function getSubscribedEvents(): array
    {
        return [Events::SUITE_BEFORE => 'handle', Events::SUITE_AFTER => 'onFinish'];
    }

    public function handle(SuiteEvent $event): void
    {
        $this->level = self::errorLevel(($event->getSettings()['error_level'] ?? null) ?: E_ALL & ~E_DEPRECATED);
        $this->previousLevel = error_reporting($this->level);
        $this->throwDeprecations = (bool) ($event->getSettings()['convert_deprecations_to_exceptions'] ?? false);
        $mode = getenv('SYMFONY_DEPRECATIONS_HELPER');
        $isBridged = false;
        if ($mode !== 'disabled' && class_exists(DeprecationErrorHandler::class)) {
            $current = set_error_handler(null);
            restore_error_handler();
            // the bridge doesn't register itself on top of the handler of an application
            class_exists(\Symfony\Component\ErrorHandler\ErrorHandler::class, false) && is_array($current) && $current[0] instanceof \Symfony\Component\ErrorHandler\ErrorHandler && restore_error_handler();
            DeprecationErrorHandler::register($mode);
            $isBridged = true;
        }
        $previous = set_error_handler($this->errorHandler(...));
        $this->bridge = $isBridged && $previous ? $previous(...) : null;
    }

    public function onFinish(SuiteEvent $event): void
    {
        restore_error_handler();
        error_reporting($this->previousLevel);
    }

    public function errorHandler(int $level, string $message, string $file, int $line): bool
    {
        if ($level === E_USER_DEPRECATED && $file === dirname(__DIR__) . DIRECTORY_SEPARATOR . 'Step.php') {
            return true; // the actor has reported it
        }
        $level === E_USER_DEPRECATED && PhpUnit::addDeprecation($message);
        $isDeprecation = (bool) ($level & (E_DEPRECATED | E_USER_DEPRECATED));
        if (!(($isDeprecation ? $this->level : $this->level & error_reporting()) & $level)) {
            return false;
        }
        if ($isDeprecation && !($this->throwDeprecations && error_reporting() & $level)) {
            $this->bridge ? ($this->bridge)($level, $message, $file, $line) : Notification::deprecate($message, "$file:$line");
            return true;
        }
        if (str_contains($message, 'Cannot modify header information')) {
            return false;
        }
        $class = match (true) {
            $isDeprecation => Exception\Deprecation::class,
            (bool) ($level & (E_NOTICE | E_USER_NOTICE)) => Exception\Notice::class,
            (bool) ($level & (E_WARNING | E_USER_WARNING)) => Exception\Warning::class,
            default => Exception\Error::class,
        };
        throw new $class($message, $level, $file, $line);
    }

    private static function errorLevel(string|int $setting): int
    {
        if (is_int($setting) || preg_match('~^-?\d+$~', $setting)) {
            return (int) $setting;
        }
        $setting = preg_replace('~\bE_STRICT\b~', '0', $setting) ?? $setting;
        preg_match('~^(?:\bE_[A-Z_]+\b|[\d\s|&^\~()])+$~', $setting) || throw new Exception\ConfigurationException("Invalid error_level: $setting");
        return (int) eval("return $setting;");
    }
}

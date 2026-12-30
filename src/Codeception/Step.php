<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Lib\ModuleContainer;
use Codeception\Step\Argument\FormattedOutput;
use Codeception\Step\Meta;
use Codeception\Util\ReflectionHelper;
use PHPUnit\Framework\Constraint\Constraint;

abstract class Step implements \Stringable
{
    public const int DEFAULT_MAX_LENGTH = 200;

    protected bool $failed = false;

    public private(set) ?\Throwable $failure = null;

    protected ?Meta $metaStep = null;

    protected ?string $file = null;

    protected ?int $line = null;

    public function __construct(protected string $action, protected array $arguments = [])
    {
    }

    public function run(?ModuleContainer $container = null)
    {
        if ($container === null) {
            return null;
        }
        $module = $container->moduleForAction($this->action) ?? throw new \RuntimeException("Action '{$this->action}' can't be called, no enabled module provides it");
        $method = $module instanceof Module ? $module::$aliases[$this->action] ?? $this->action : $this->action;
        return $module->$method(...array_values($this->arguments));
    }

    public function getName(): string
    {
        return ReflectionHelper::getClassShortName($this);
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getArguments(): array
    {
        return $this->arguments;
    }

    public function hasFailed(): bool
    {
        return $this->failed;
    }

    public function setFailure(\Throwable $failure): void
    {
        $this->failure = $failure;
        $this->failed = true;
    }

    public function setFailed(bool $failed): void
    {
        $this->failed = $failed;
    }

    public function getMetaStep(): ?Meta
    {
        return $this->metaStep;
    }

    public function setMetaStep(?Meta $metaStep): void
    {
        $this->metaStep = $metaStep;
    }

    public function setLocation(string $file, int $line): void
    {
        [$this->file, $this->line] = [$file, $line];
    }

    public function getLocation(): ?string
    {
        return $this->file === null ? null : codecept_relative_path($this->file) . ":$this->line";
    }

    public function getFilePath(): ?string
    {
        return $this->file === null ? null : codecept_relative_path($this->file);
    }

    public function getLineNumber(): ?int
    {
        return $this->line;
    }

    public function getHumanizedActionWithoutArguments(): string
    {
        return self::withApostrophe($this->humanize($this->getAction()));
    }

    public function getHumanizedArguments(int $maxLength = self::DEFAULT_MAX_LENGTH): string
    {
        return $this->getArgumentsAsString($maxLength);
    }

    public function getPrefix(): string
    {
        return 'I ';
    }

    public function getHumanizedAction(): string
    {
        return $this->humanize($this->getAction());
    }

    protected function humanize(string $name): string
    {
        static $known = [];
        if (isset($known[$name])) {
            return $known[$name];
        }
        $words = mb_strtolower(preg_replace('~(?<=[\p{Ll}\d])(?=\p{Lu})|(?<=\p{Lu})(?=\p{Lu}\p{Ll})|_~u', ' ', $name) ?? $name);
        return $known[$name] = preg_replace('~^dont\b~', "don't", $words) ?? $words;
    }

    public function getArgumentsAsString(int $maxLength = self::DEFAULT_MAX_LENGTH): string
    {
        $arguments = [];
        foreach ($this->arguments as $argument) {
            $arguments[] = self::export($argument);
        }
        if ($maxLength === 0) {
            return implode(',', $arguments);
        }
        $available = max(0, $maxLength - max(0, count($arguments) - 1));
        if (array_sum(array_map(strlen(...), $arguments)) > $available && array_sum($lengths = array_map(mb_strlen(...), $arguments)) > $available) {
            asort($lengths);
            $left = count($lengths);
            foreach ($lengths as $i => $length) {
                $share = intdiv($available, $left--);
                if ($length > $share) {
                    $arguments[$i] = self::shorten($arguments[$i], $share);
                }
                $available -= min($length, $share);
            }
        }
        return implode(',', $arguments);
    }

    private static function shorten(string $argument, int $length): string
    {
        return str_ends_with($argument, '"')
            ? mb_substr($argument, 0, max(1, $length - 4)) . '..."'
            : mb_substr($argument, 0, max(0, $length - 3)) . '...';
    }

    public function toString(int $maxLength): string
    {
        $action = $this->getHumanizedAction();
        return "$action " . $this->getArgumentsAsString(max(1, $maxLength - mb_strlen($action) - 1));
    }

    public function getPhpCode(int $maxLength): string
    {
        $call = "\$I->{$this->getAction()}(";
        return $call . $this->getArgumentsAsString(max(1, $maxLength - mb_strlen($call) - 1)) . ')';
    }

    public function __toString(): string
    {
        return $this->toString(self::DEFAULT_MAX_LENGTH);
    }

    public function getSentence(): string
    {
        return $this->getPrefix() . self::withApostrophe(rtrim($this->toString(self::DEFAULT_MAX_LENGTH)));
    }

    public function getHtml(): string
    {
        $arguments = $this->arguments ? ' <span style="color: #732E81">' . htmlspecialchars($this->getArgumentsAsString(PHP_INT_MAX)) . '</span>' : '';
        return htmlspecialchars($this->getPrefix() . self::withApostrophe($this->getHumanizedAction())) . $arguments;
    }

    private static function withApostrophe(string $text): string
    {
        return preg_replace('~^cant\b~', "can't", $text) ?? $text;
    }

    private static function export(mixed $argument): string
    {
        $argument = $argument === null || is_scalar($argument) ? $argument : self::simplify($argument);
        return strtr((string) json_encode($argument, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR), ['\\\\' => '\\'] + (is_string($argument) ? ['\\"' => '"'] : []));
    }

    private static function simplify(mixed $value, int $depth = 0): mixed
    {
        return match (true) {
            is_array($value) => $depth > 7 ? '...' : array_map(static fn(mixed $item) => self::simplify($item, $depth + 1), $value),
            is_resource($value) => (string) $value,
            !is_object($value) => $value,
            $value instanceof FormattedOutput => $value->getOutput(),
            $value instanceof \UnitEnum => $value::class . "::$value->name",
            $value instanceof \Stringable => (string) $value,
            class_exists(\Facebook\WebDriver\WebDriverBy::class, false) && $value instanceof \Facebook\WebDriver\WebDriverBy && class_exists(\Codeception\Util\Locator::class) => \Codeception\Util\Locator::humanReadableString($value),
            $value instanceof Constraint => $value->toString(),
            $value instanceof \PHPUnit\Framework\MockObject\Stub => self::nameStub($value),
            default => get_debug_type($value),
        };
    }

    private static function nameStub(\PHPUnit\Framework\MockObject\Stub $stub): string
    {
        return get_parent_class($stub) ?: array_find(class_implements($stub), static fn(string $name) => !str_starts_with($name, 'PHPUnit\\')) ?? 'Stub';
    }
}

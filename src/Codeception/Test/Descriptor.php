<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Step\Comment;
use Codeception\Test\Interfaces\Descriptive;
use Codeception\TestInterface;
use PHPUnit\Framework\SelfDescribing;
use PHPUnit\Framework\TestCase;

final class Descriptor
{
    public static function getTestSignature(TestInterface|Descriptive|SelfDescribing $test): string
    {
        return match (true) {
            $test instanceof Descriptive => $test->getSignature(),
            $test instanceof TestCase => $test::class . ':' . $test->name(),
            default => $test->toString(),
        };
    }

    public static function getTestSignatureUnique(TestInterface|Descriptive|SelfDescribing $test): string
    {
        $metadata = method_exists($test, 'getMetadata') ? $test->getMetadata() : null;
        $suffix = '';
        if ($metadata instanceof Metadata && $env = $metadata->getCurrent('env')) {
            $suffix .= ":$env";
        }
        if ($example = $metadata?->getCurrent('example')) {
            $suffix .= ':' . self::hash($example);
        }
        return self::getTestSignature($test) . $suffix;
    }

    private static function hash(array $example): string
    {
        array_walk_recursive($example, static function (mixed &$value): void {
            $value = $value instanceof \UnitEnum && !$value instanceof \BackedEnum ? $value->name : $value;
        });
        $json = json_encode($example);
        if ($json === false) {
            $json = json_encode($example, JSON_PARTIAL_OUTPUT_ON_ERROR) . serialize(array_map(static fn(mixed $value) => is_object($value) ? $value::class : $value, $example));
        }
        return substr(sha1($json), 0, 7);
    }

    public static function getTestAsString(TestInterface|Descriptive|SelfDescribing $test): string
    {
        return $test->toString();
    }

    public static function getTestFileName(TestInterface|Descriptive|SelfDescribing $test): string
    {
        $file = match (true) {
            $test instanceof Descriptive => $test->getFileName(),
            default => (string) new \ReflectionClass($test)->getFileName(),
        };
        return codecept_relative_path((string) realpath($file) ?: $file);
    }

    public static function getTestFullName(TestInterface|Descriptive|SelfDescribing $test): string
    {
        return self::getTestFileName($test) . self::getNameInFile($test);
    }

    public static function getNameInFile(TestInterface|Descriptive|SelfDescribing $test): string
    {
        $name = match (true) {
            $test instanceof Cept => '',
            $test instanceof TestInterface => $test->getMetadata()->getName(),
            $test instanceof TestCase => $test->name(),
            default => '',
        };
        $index = $test instanceof TestInterface ? $test->getMetadata()->getIndex() : null;
        return ($name === '' ? '' : ":$name") . match (true) {
            $index === null => '',
            is_int($index) => "#$index",
            default => '@' . preg_replace('~\R~', '.', $index),
        };
    }

    public static function getTestCaseNameAsString(string $name): string
    {
        return mb_ucfirst(self::humanize(preg_replace('~^test_?(?=[\p{Lu}_])~u', '', $name) ?? $name));
    }

    public static function humanize(string $method): string
    {
        if (!preg_match('~\W~', $method)) {
            return trim(strtolower(preg_replace('~(?<=[a-z\d])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])|_~', ' ', $method) ?? $method));
        }
        return trim(mb_strtolower(preg_replace('~(?<=[\p{Ll}\d])(?=\p{Lu})|(?<=\p{Lu})(?=\p{Lu}\p{Ll})|_~u', ' ', $method) ?? $method));
    }

    public static function exampleSuffix(Metadata $metadata): string
    {
        $index = $metadata->getIndex();
        $example = $metadata->getCurrent('example');
        return match (true) {
            $example !== null => ' | ' . new Comment('', (array) $example)->getArgumentsAsString(80),
            is_string($index) => " | \"$index\"",
            $index !== null => " | #$index",
            default => '',
        };
    }
}

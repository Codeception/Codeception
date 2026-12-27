<?php

declare(strict_types=1);

namespace Codeception\Lib;

use Codeception\Exception\ConfigurationException;
use Codeception\Internal\Files;
use Dotenv\Repository\RepositoryBuilder;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Yaml\Yaml;

class ParamsLoader
{
    /** @var array<string, mixed> values by file, as a file that declares functions can't be loaded again */
    private static array $php = [];

    /** @var array<string, mixed> */
    private static array $replaced = [];

    /** @var array<string, mixed> */
    private static array $added = [];

    public static function load(string|array $source): array
    {
        if (is_array($source)) {
            return $source;
        }
        if ($source === 'env' || $source === 'environment') {
            return self::$replaced + self::environment();
        }
        $file = codecept_absolute_path($source);
        is_file($file) || throw new ConfigurationException("Params file $file can't be found");
        try {
            $values = match (pathinfo($file, PATHINFO_EXTENSION)) {
                'php' => self::$php[$file] ??= require $file,
                'yml', 'yaml' => self::parseYaml($file),
                'json' => json_decode(Files::read($file), true, flags: JSON_THROW_ON_ERROR),
                'ini' => ($values = @parse_ini_file($file)) === false ? throw new \RuntimeException(error_get_last()['message'] ?? 'Its syntax is invalid') : $values,
                'xml' => self::childrenOf(\Dom\XMLDocument::createFromString(Files::read($file), LIBXML_NOERROR)->documentElement),
                default => preg_match('~\.env(?:\.[\w-]+)*$~', $file) ? self::loadDotenv($file) : throw new ConfigurationException("Params can't be loaded from $file, its format isn't supported"),
            };
        } catch (ConfigurationException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new ConfigurationException("Failed loading params from $file\n{$e->getMessage()}", previous: $e);
        }
        return is_array($values) ? $values : throw new ConfigurationException("Failed loading params from $file\nIt doesn't contain an array");
    }

    private static function parseYaml(string $file): array
    {
        $values = Yaml::parseFile($file, Yaml::PARSE_CONSTANT) ?? [];
        $values = is_array($values) ? $values['parameters'] ?? $values : $values;
        return is_array($values) ? $values : throw new ConfigurationException("Params file $file is invalid");
    }

    private static function childrenOf(?\Dom\Element $parent): array
    {
        $values = [];
        for ($parameter = $parent?->firstElementChild; $parameter; $parameter = $parameter->nextElementSibling) {
            $key = $parameter->getAttribute('key') ?? ($parameter->localName === 'parameter' ? '' : $parameter->localName);
            $key === '' ? $values[] = self::valueOf($parameter) : $values[$key] = self::valueOf($parameter);
        }
        return $values;
    }

    private static function valueOf(\Dom\Element $parameter): mixed
    {
        $value = (string) $parameter->textContent;
        return match ($parameter->getAttribute('type')) {
            'collection' => self::childrenOf($parameter),
            'constant' => constant($value),
            'bool', 'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                ?? throw new ConfigurationException("Invalid boolean value '$value' for parameter '" . ($parameter->getAttribute('key') ?? $parameter->localName) . "'"),
            'int', 'integer' => (int) $value,
            'float', 'double' => (float) $value,
            default => $value,
        };
    }

    private static function environment(): array
    {
        return array_filter($_SERVER, is_scalar(...)) + $_ENV + getenv();
    }

    private static function loadDotenv(string $file): array
    {
        $before = self::environment();
        $values = self::readDotenv($file);
        self::$replaced += array_diff_key(array_intersect_key($before, $values), self::$added);
        self::$added += array_diff_key($values, $before);
        return $values;
    }

    private static function readDotenv(string $file): array
    {
        if (class_exists(\Dotenv\Dotenv::class) && class_exists(RepositoryBuilder::class) && is_callable([RepositoryBuilder::class, 'createWithDefaultAdapters'])) {
            return \Dotenv\Dotenv::create(RepositoryBuilder::createWithDefaultAdapters()->make(), dirname($file), basename($file))->load();
        }
        class_exists(Dotenv::class) || throw new ConfigurationException("A library is needed to read $file, install it with: composer require --dev symfony/dotenv");
        $dotenv = new Dotenv();
        $values = $dotenv->parse(Files::read($file), $file);
        $dotenv->populate($values);
        return $values;
    }
}

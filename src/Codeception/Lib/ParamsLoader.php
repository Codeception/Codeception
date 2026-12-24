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

    public static function load(string|array $source): array
    {
        if (is_array($source)) {
            return $source;
        }
        if ($source === 'env' || $source === 'environment') {
            return array_filter($_SERVER, is_scalar(...)) + $_ENV + getenv();
        }
        $file = codecept_absolute_path($source);
        is_file($file) || throw new ConfigurationException("Params file $file can't be found");
        try {
            $values = match (true) {
                str_ends_with($file, '.php') => self::$php[$file] ??= require $file,
                (bool) preg_match('~\.ya?ml$~', $file) => self::parseYaml($file),
                str_ends_with($file, '.json') => json_decode(Files::read($file), true, flags: JSON_THROW_ON_ERROR),
                str_ends_with($file, '.ini') => ($values = @parse_ini_file($file)) === false ? throw new \RuntimeException(error_get_last()['message'] ?? 'Its syntax is invalid') : $values,
                str_ends_with($file, '.xml') => self::parseXml($file),
                (bool) preg_match('~\.env(?:\.[\w-]+)*$~', $file) => self::loadDotenv($file),
                default => throw new ConfigurationException("Params can't be loaded from $file, its format isn't supported"),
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

    private static function parseXml(string $file): array
    {
        extension_loaded('simplexml') || throw new ConfigurationException('The extension simplexml is required to read ' . $file);
        return self::childrenOf(@simplexml_load_file($file) ?: throw new ConfigurationException("Params file $file isn't valid XML"));
    }

    private static function childrenOf(\SimpleXMLElement $parent): array
    {
        $values = [];
        foreach ($parent->children() ?? [] as $parameter) {
            $key = (string) ($parameter['key'] ?? ($parameter->getName() === 'parameter' ? '' : $parameter->getName()));
            $key === '' ? $values[] = self::valueOf($parameter) : $values[$key] = self::valueOf($parameter);
        }
        return $values;
    }

    private static function valueOf(\SimpleXMLElement $parameter): mixed
    {
        $value = (string) $parameter;
        return match ((string) $parameter['type']) {
            'collection' => self::childrenOf($parameter),
            'constant' => constant($value),
            'bool', 'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                ?? throw new ConfigurationException("Invalid boolean value '$value' for parameter '" . ($parameter['key'] ?? $parameter->getName()) . "'"),
            'int', 'integer' => (int) $value,
            'float', 'double' => (float) $value,
            default => $value,
        };
    }

    private static function loadDotenv(string $file): array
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

<?php

declare(strict_types=1);

namespace Codeception\Lib;

use Codeception\Exception\ConfigurationException;
use Dotenv\Repository\RepositoryBuilder;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Yaml\Yaml;

class ParamsLoader
{
    /** @var array<string, mixed> what files returned: the configuration may be loaded again, but they may declare functions */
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
                str_ends_with($file, '.json') => json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR),
                str_ends_with($file, '.ini') => ($values = @parse_ini_file($file)) === false ? throw new \RuntimeException(error_get_last()['message']) : $values,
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
        $read = static function (\SimpleXMLElement $element) use (&$read): mixed {
            $value = (string) $element;
            return match ((string) $element['type']) {
                'collection' => self::collect($element, $read),
                'constant' => constant($value),
                'bool', 'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                    ?? throw new ConfigurationException("Invalid boolean value '$value' for parameter '$element[key]'"),
                'int', 'integer' => (int) $value,
                'float', 'double' => (float) $value,
                default => $value,
            };
        };
        extension_loaded('simplexml') || throw new ConfigurationException('The extension simplexml is required to read ' . $file);
        return self::collect(@simplexml_load_file($file) ?: throw new ConfigurationException("Params file $file isn't valid XML"), $read);
    }

    private static function collect(\SimpleXMLElement $parent, callable $read): array
    {
        $values = [];
        foreach ($parent->children() as $parameter) {
            $key = (string) ($parameter['key'] ?? ($parameter->getName() === 'parameter' ? '' : $parameter->getName()));
            $key === '' ? $values[] = $read($parameter) : $values[$key] = $read($parameter);
        }
        return $values;
    }

    private static function loadDotenv(string $file): array
    {
        if (class_exists(\Dotenv\Dotenv::class)) {
            return \Dotenv\Dotenv::create(RepositoryBuilder::createWithDefaultAdapters()->make(), dirname($file), basename($file))->load();
        }
        class_exists(Dotenv::class) || throw new ConfigurationException("A library is needed to read $file, install it with: composer require --dev symfony/dotenv");
        $dotenv = new Dotenv();
        $values = $dotenv->parse(file_get_contents($file), $file);
        $dotenv->populate($values);
        return $values;
    }
}

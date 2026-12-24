<?php

declare(strict_types=1);

namespace Codeception\Lib;

use Codeception\Exception\ConfigurationException;
use Dotenv\Repository\RepositoryBuilder;
use Symfony\Component\Yaml\Yaml;

class ParamsLoader
{
    private const string DOTENV = '~(?:^|[/\\\\])[^/\\\\]*\.env(?:\.[\w-]+)*$~';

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
                str_ends_with($file, '.php') => require $file,
                (bool) preg_match('~\.ya?ml$~', $file) => self::parseYaml($file),
                str_ends_with($file, '.json') => json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR),
                str_ends_with($file, '.ini') => @parse_ini_file($file),
                str_ends_with($file, '.xml') => self::parseXml($file),
                (bool) preg_match(self::DOTENV, $file) => self::loadDotenv($file),
                default => throw new ConfigurationException("Params can't be loaded from $file, its format isn't supported"),
            };
        } catch (\JsonException | \RuntimeException | \LogicException $e) {
            throw $e instanceof ConfigurationException ? $e : new ConfigurationException("Failed loading params from $file\n{$e->getMessage()}", previous: $e);
        }
        return is_array($values) ? $values : throw new ConfigurationException("Failed loading params from $file\nIt doesn't contain an array");
    }

    public static function isDotenv(string|array $source): bool
    {
        return is_string($source) && preg_match(self::DOTENV, $source);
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
        $content = file_get_contents($file);
        return match (true) {
            class_exists(\Dotenv\Dotenv::class) => \Dotenv\Dotenv::create(RepositoryBuilder::createWithDefaultAdapters()->make(), dirname($file), basename($file))->load(),
            class_exists(\Symfony\Component\Dotenv\Dotenv::class) => new \Symfony\Component\Dotenv\Dotenv()->parse($content, $file),
            default => self::parseDotenv($content),
        };
    }

    public static function parseDotenv(string $content): array
    {
        $values = [];
        $content = preg_replace('~^\xEF\xBB\xBF~', '', $content) . "\n";
        $line = '~\G\s*+(?:\#[^\n]*+|(?:export\h+)?([\w.]++)\h*+=\h*+(?:"((?:[^"\\\\]|\\\\.)*+)"(?:\#[^\n]*+)?|\'([^\']*+)\'(?:\#[^\n]*+)?|((?!["\'#])[^\r\n]*?)|)\h*+(?:(?<=[\s=])\#[^\n]*+)?)\r?+(?:\n|$)~s';
        for ($offset = 0; trim(substr($content, $offset)) !== ''; $offset += strlen($match[0])) {
            if (!preg_match($line, $content, $match, PREG_UNMATCHED_AS_NULL, $offset)) {
                $number = substr_count(rtrim(substr($content, 0, $offset)), "\n") + 1;
                throw new ConfigurationException("Invalid variable after line $number of the environment file: " . strtok(ltrim(substr($content, $offset)), "=\n"));
            }
            if (isset($match[1])) {
                $values[$match[1]] = $match[3] ?? self::expand($match[2] ?? $match[4] ?? '', $values, isset($match[2]));
            }
        }
        return $values;
    }

    private static function expand(string $value, array $values, bool $isQuoted): string
    {
        $escape = $isQuoted ? '\\\\(.)|' : '(?!)()|';
        return preg_replace_callback('~' . $escape . '\$\{(\w+)\}|\$(\w+)~s', static function (array $match) use ($values): string {
            if (($match[1] ?? '') !== '') {
                return ['n' => "\n", 'r' => "\r", 't' => "\t", '"' => '"', '\\' => '\\', '$' => '$'][$match[1]] ?? $match[0];
            }
            $name = ($match[2] ?? '') !== '' ? $match[2] : $match[3];
            return (string) ($values[$name] ?? getenv($name));
        }, $value);
    }
}

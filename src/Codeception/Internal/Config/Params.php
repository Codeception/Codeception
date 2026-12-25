<?php

declare(strict_types=1);

namespace Codeception\Internal\Config;

use Codeception\Lib\ParamsLoader;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final class Params
{
    /** YAML forbids unquoted scalars that start with a percent sign: this character in front makes them valid. */
    private const string UNQUOTED = "\u{E000}";

    /** @param list<string|array> $sources */
    public static function load(array $sources): array
    {
        if (!$sources) {
            return [];
        }
        $params = array_merge(...array_map(ParamsLoader::load(...), $sources));
        return self::apply($params, $params);
    }

    public static function parseYaml(string $yaml, ?array $params): mixed
    {
        $isAccepted = static fn(array $match) => $params === null || self::find($match[1], $params, $match) !== $match;
        $yaml = preg_replace_callback('~(?<![^\s\[{,])%([\w.:-]+)%~', static fn(array $match) => ($isAccepted($match) ? self::UNQUOTED : '') . $match[0], $yaml) ?? $yaml;
        return self::apply(SimpleYaml::parse($yaml) ?? Yaml::parse($yaml, Yaml::PARSE_CONSTANT), $params ?? []);
    }

    public static function apply(mixed $config, array $params): mixed
    {
        if (is_array($config)) {
            $applied = [];
            foreach ($config as $key => $value) {
                $applied[is_string($key) ? self::replace($key, $params) : $key] = self::apply($value, $params);
            }
            return $applied;
        }
        if (!is_string($config)) {
            return $config;
        }
        if (!preg_match('~^(' . self::UNQUOTED . '?)(%([\w.:-]+)%)$~u', $config, $match)) {
            return self::replace($config, $params);
        }
        $value = self::find($match[3], $params, $match[2]);
        return $match[1] !== '' && is_string($value) && $value !== $match[2] ? self::typed($value) : $value;
    }

    private static function replace(string $text, array $params): string
    {
        $text = str_replace(self::UNQUOTED, '', $text);
        return preg_replace_callback('~%([\w.:-]+)%~', static function (array $match) use ($params): string {
            $value = self::find($match[1], $params, $match[0]);
            return is_array($value) || is_object($value) ? $match[0] : (string) $value;
        }, $text) ?? $text;
    }

    private static function typed(string $value): mixed
    {
        if (!preg_match('~^(?:|\~|(?!-$)[\w.+-]+|"[^"]*"|\'[^\']*\'|\[.*\]|\{.*\})$~Ds', $value)) {
            return $value;
        }
        try {
            return Yaml::parse($value);
        } catch (ParseException) {
            return $value;
        }
    }

    private static function find(string $name, array $params, mixed $default): mixed
    {
        if (array_key_exists($name, $params)) {
            return $params[$name];
        }
        foreach (explode('.', $name) as $key) {
            if (!is_array($params) || !array_key_exists($key, $params)) {
                return $default;
            }
            $params = $params[$key];
        }
        return $params;
    }

    public static function environment(): array
    {
        // makes Symfony applications override the variables
        $variables = array_filter(array_diff_key($_ENV, ['SYMFONY_DOTENV_VARS' => 1]), is_scalar(...)) + getenv();
        // proc_open() drops empty values of a map
        return array_map(static fn(int|string $name, mixed $value) => "$name=$value", array_keys($variables), $variables);
    }
}

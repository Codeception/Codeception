<?php

declare(strict_types=1);

namespace Codeception\Lib;

use Codeception\Exception\ConfigurationException;
use Dotenv\Dotenv as PhpDotenv;
use Dotenv\Repository\RepositoryBuilder;
use Exception;
use SimpleXMLElement;
use Symfony\Component\Dotenv\Dotenv as SymfonyDotenv;
use Symfony\Component\Yaml\Yaml;

use function codecept_absolute_path;
use function codecept_relative_path;
use function file_exists;
use function file_get_contents;
use function parse_ini_file;
use function preg_match;
use function simplexml_load_file;

class ParamsLoader
{
    /**
     * original values of environment variables which were replaced by .env files
     *
     * @var array<string, mixed>
     */
    private static array $replacedEnvVars = [];

    /**
     * environment variables which were added by .env files
     *
     * @var array<string, mixed>
     */
    private static array $addedEnvVars = [];

    /**
     * @throws ConfigurationException
     */
    public static function load(array|string $paramStorage): array
    {
        if (is_array($paramStorage)) {
            return $paramStorage;
        }

        if (in_array($paramStorage, ['env', 'environment'])) {
            return self::$replacedEnvVars + $_SERVER;
        }

        $paramsFile = codecept_absolute_path($paramStorage);
        if (!file_exists($paramsFile)) {
            throw new ConfigurationException("Params file {$paramsFile} not found");
        }

        $loaderMappings = [
            'loadYamlFile'   => '#\.ya?ml$#',
            'loadIniFile'    => '#\.ini$#',
            'loadPhpFile'    => '#\.php$#',
            'loadDotEnvFile' => '#(\.env(\.|$))#',
            'loadXmlFile'    => '#\.xml$#',
        ];

        foreach ($loaderMappings as $method => $pattern) {
            if (preg_match($pattern, $paramStorage)) {
                try {
                    return self::$method($paramsFile);
                } catch (Exception $e) {
                    throw new ConfigurationException("Failed loading params from {$paramsFile}\n" . $e->getMessage());
                }
            }
        }

        throw new ConfigurationException("Params can't be loaded from `{$paramsFile}`.");
    }

    /**
     * @throws ConfigurationException
     */
    private static function loadIniFile(string $file): array
    {
        $params = parse_ini_file($file);
        return self::validateParams($params, $file);
    }

    /**
     * @throws ConfigurationException
     */
    private static function loadPhpFile(string $file): array
    {
        $params = require $file;
        return self::validateParams($params, $file);
    }

    /**
     * @throws ConfigurationException
     */
    private static function loadYamlFile(string $file): array
    {
        $params = Yaml::parse(self::getFileContents($file), Yaml::PARSE_CONSTANT);
        return self::validateParams($params['parameters'] ?? $params, $file);
    }

    /**
     * @throws ConfigurationException
     */
    private static function loadXmlFile(string $file): array
    {
        if (!extension_loaded('simplexml')) {
            throw new ConfigurationException('`simplexml` extension is required to parse .xml files.');
        }

        $paramsToArray = function (SimpleXMLElement $params) use (&$paramsToArray): array {
            $a = [];
            foreach ($params as $param) {
                $key = isset($param['key']) ? (string)$param['key'] : $param->getName();
                $type = isset($param['type']) ? (string)$param['type'] : 'string';
                $value = (string)$param;
                $a[$key] = match ($type) {
                    'bool', 'boolean' => self::parseBoolParam($value, $key),
                    'int', 'integer' => (int)$value,
                    'float', 'double' => (float)$value,
                    'constant' => constant($value),
                    'collection' => $paramsToArray($param),
                    default => (string)$param,
                };
            }
            return $a;
        };

        $simpleXMLElement = simplexml_load_file($file);
        if ($simpleXMLElement === false) {
            throw new ConfigurationException("Params can't be loaded from `{$file}`.");
        }
        $params = $paramsToArray($simpleXMLElement);
        return self::validateParams($params, $file);
    }

    /**
     * @throws ConfigurationException
     */
    private static function parseBoolParam(string $value, string $key): bool
    {
        $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($bool === null) {
            throw new ConfigurationException("Invalid boolean value '{$value}' for parameter '{$key}'");
        }
        return $bool;
    }

    /**
     * @throws ConfigurationException
     */
    private static function loadDotEnvFile(string $file): array
    {
        // phpdotenv replaces existing environment variables, remember their values for `env` params
        $before = $_SERVER;
        $params = self::readDotEnvFile($file);
        self::$replacedEnvVars += array_diff_key(array_intersect_key($before, $params), self::$addedEnvVars);
        self::$addedEnvVars += array_diff_key($params, $before);
        return $params;
    }

    /**
     * @throws ConfigurationException
     */
    private static function readDotEnvFile(string $file): array
    {
        if (
            class_exists(PhpDotenv::class) &&
            class_exists(RepositoryBuilder::class) &&
            method_exists(RepositoryBuilder::class, 'createWithDefaultAdapters')
        ) {
            $repository = RepositoryBuilder::createWithDefaultAdapters()->make();
            $dotenv = PhpDotenv::create($repository, codecept_root_dir(), codecept_relative_path($file));
            return $dotenv->load();
        }

        if (class_exists(SymfonyDotenv::class)) {
            $symfonyDotEnv = new SymfonyDotenv();
            $values = $symfonyDotEnv->parse(self::getFileContents($file), $file);
            $symfonyDotEnv->populate($values);
            return $values;
        }

        throw new ConfigurationException(
            "`vlucas/phpdotenv:5.*` or `symfony/dotenv` library is required to parse .env files.\n" .
            "Please install it via composer, e.g.: composer require vlucas/phpdotenv"
        );
    }

    /**
     * @throws ConfigurationException
     */
    private static function getFileContents(string $file): string
    {
        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new ConfigurationException("Params can't be loaded from `{$file}`.");
        }
        return $contents;
    }

    /**
     * @throws ConfigurationException
     */
    private static function validateParams(mixed $params, string $file): array
    {
        if (!is_array($params)) {
            throw new ConfigurationException("Params can't be loaded from `{$file}`.");
        }
        return $params;
    }
}

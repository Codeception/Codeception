<?php

declare(strict_types=1);

use Codeception\Configuration;
use Codeception\Util\Debug;

function codecept_debug(mixed $data): void
{
    Debug::debug($data);
}

function codecept_pause(array $vars = []): void
{
    Debug::pause($vars, debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 2)[1]['object'] ?? null);
}

function codecept_root_dir(?string $appendPath = ''): string
{
    return Configuration::projectDir() . $appendPath;
}

function codecept_output_dir(?string $appendPath = ''): string
{
    return Configuration::outputDir() . $appendPath;
}

function codecept_log_dir(?string $appendPath = ''): string
{
    return Configuration::outputDir() . $appendPath;
}

function codecept_data_dir(?string $appendPath = ''): string
{
    return Configuration::dataDir() . $appendPath;
}

function codecept_is_path_absolute(string $path): bool
{
    return \Codeception\Util\PathResolver::isPathAbsolute($path);
}

function codecept_relative_path(string $path): string
{
    $root = Configuration::projectDir();
    return str_starts_with($path, $root) ? substr($path, strlen($root)) : \Codeception\Util\PathResolver::getRelativeDir($path, $root);
}

function codecept_absolute_path(string $path): string
{
    return codecept_is_path_absolute($path) ? $path : Configuration::projectDir() . $path;
}

function codecept_log(): \Monolog\Logger
{
    return \Codeception\Extension\Logger::getLogger();
}

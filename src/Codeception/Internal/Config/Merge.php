<?php

declare(strict_types=1);

namespace Codeception\Internal\Config;

final class Merge
{
    public static function all(array ...$configs): array
    {
        return array_reduce($configs, self::deep(...), []);
    }

    public static function deep(mixed $base, mixed $override): mixed
    {
        if (is_array($base) && $override === null) {
            return $base;
        }
        if (!is_array($base) || !is_array($override) || $base === []) {
            return $override;
        }
        if (array_is_list($base) && array_is_list($override)) {
            return [...$override, ...array_filter($base, static fn($value) => !in_array($value, $override, true))];
        }
        foreach ($override as $key => $value) {
            $base[$key] = array_key_exists($key, $base) ? self::deep($base[$key], $value) : $value;
        }
        return $base;
    }
}

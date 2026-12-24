<?php

declare(strict_types=1);

namespace Codeception\Lib\Connector\Shared;

trait PhpSuperGlobalsConverter
{
    protected function remapFiles(array $requestFiles): array
    {
        $files = [];
        foreach ($requestFiles as $name => $info) {
            if (!is_array($info)) {
                continue;
            }
            $name = strtr((string) $name, ' .', '__');
            if (isset($info['tmp_name']) || (isset($info['error']) && !is_array($info['error']))) {
                $files[$name] = $info;
                continue;
            }
            $files[$name] = [];
            foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $attribute) {
                $files[$name][$attribute] = $this->pluckFileAttribute($info, $attribute);
            }
        }
        return $files;
    }

    private function pluckFileAttribute(array $info, string $attribute): mixed
    {
        if (isset($info['tmp_name']) && !is_array($info['tmp_name'])) {
            return $info[$attribute] ?? null;
        }
        return array_map(fn(mixed $nested) => is_array($nested) ? $this->pluckFileAttribute($nested, $attribute) : null, $info);
    }

    protected function remapRequestParameters(array $parameters): array
    {
        parse_str(http_build_query($parameters), $result);
        return $result;
    }
}

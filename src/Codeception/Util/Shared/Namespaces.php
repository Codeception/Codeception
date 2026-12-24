<?php

declare(strict_types=1);

namespace Codeception\Util\Shared;

trait Namespaces
{
    /** @return string[] */
    protected function breakParts(string $class): array
    {
        return explode('\\', trim(strtr(preg_replace(['~\.php$~', '~^\.[/\\\\]~'], '', $class) ?? $class, '/', '\\'), '\\'));
    }

    protected function getShortClassName(string $class): string
    {
        $parts = $this->breakParts($class);
        return $parts[count($parts) - 1];
    }

    protected function getNamespaces(string $class): array
    {
        return array_values(array_filter(array_slice($this->breakParts($class), 0, -1), static fn(string $part) => $part !== ''));
    }

    protected function getNamespaceString(string $class): string
    {
        return implode('\\', $this->getNamespaces($class));
    }

    protected function getNamespaceHeader(string $class): string
    {
        $namespace = $this->getNamespaceString($class);
        return $namespace === '' ? '' : "\nnamespace $namespace;\n";
    }
}

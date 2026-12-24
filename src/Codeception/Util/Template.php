<?php

declare(strict_types=1);

namespace Codeception\Util;

class Template
{
    private array $vars = [];

    public function __construct(private readonly string $template, private readonly string $placeholderStart = '{{', private readonly string $placeholderEnd = '}}')
    {
    }

    public function place(string $var, mixed $value): static
    {
        $this->vars[$var] = $value;
        return $this;
    }

    public function setVars(array $vars): static
    {
        $this->vars = $vars;
        return $this;
    }

    public function getVar(string $name): mixed
    {
        return $this->find($name, null);
    }

    private function find(string $name, mixed $default): mixed
    {
        $value = $this->vars;
        foreach (explode('.', $name) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return $default;
            }
            $value = $value[$key];
        }
        return $value;
    }

    public function produce(): string
    {
        [$start, $end] = [preg_quote($this->placeholderStart, '~'), preg_quote($this->placeholderEnd, '~')];
        return preg_replace_callback("~$start\s*([\w.]+)\s*$end~", function (array $match): string {
            $value = $this->find($match[1], $match[0]);
            return $value === null || is_scalar($value) || $value instanceof \Stringable ? (string) $value : $match[0];
        }, $this->template) ?? $this->template;
    }
}

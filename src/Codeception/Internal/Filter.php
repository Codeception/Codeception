<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Exception\ConfigurationException;
use Codeception\Test\Descriptor;
use Codeception\Test\Gherkin;
use Codeception\TestInterface;

final readonly class Filter
{
    private string $method;

    private string $pattern;

    private ?\Closure $matchesIndex;

    /** @param bool $isMethod whether the filter was given behind a file, where `^` stands for the beginning of the method */
    public function __construct(string $filter, private bool $isMethod = false)
    {
        if (@preg_match($filter, '') !== false) {
            [$this->pattern, $this->method, $this->matchesIndex] = [$filter, '', null];
            return;
        }
        $matchesIndex = null;
        if (preg_match('~^(.*?)#(\d+)(?:-(\d+))?$~s', $filter, $match)) {
            [, $filter, $from] = $match;
            $to = $match[3] ?? $from;
            $matchesIndex = static fn(int|string|null $index) => is_int($index) && $index >= $from && $index <= $to;
        } elseif (preg_match('~^(.*?)@(.+)$~s', $filter, $match)) {
            [, $filter, $name] = $match;
            $matchesIndex = static fn(int|string|null $index) => is_string($index) && ($index === $name || @preg_match('~^(?:' . str_replace('~', '\~', $name) . ')$~i', $index));
        }
        $this->method = $filter;
        $this->matchesIndex = $matchesIndex;
        $pattern = '~' . str_replace('~', '\~', $filter) . '~i';
        $isValid = @preg_match($pattern, '') !== false;
        if (!$isValid && !str_contains($filter, '\\')) {
            throw new ConfigurationException("Invalid filter `$filter`" . strstr(error_get_last()['message'] ?? '', ': '));
        }
        $this->pattern = $isValid ? $pattern : '~' . preg_quote($filter, '~') . '~i';
    }

    public function accepts(TestInterface $test): bool
    {
        $metadata = $test->getMetadata();
        if ($this->matchesIndex && !($this->matchesIndex)($metadata->getIndex())) {
            return false;
        }
        if ($this->pattern === '~~i' || strcasecmp($metadata->getName(), $this->method) === 0) {
            return true;
        }
        $index = $metadata->getIndex();
        $signature = Descriptor::getTestSignature($test);
        // titles of scenarios contain their example
        $full = $signature . ($index === null || $test instanceof Gherkin ? '' : ' with data set ' . (is_int($index) ? "#$index" : "\"$index\""));
        if (preg_match($this->isMethod ? preg_replace('~(?<![\[\\\\])\^~', ':', $this->pattern) : $this->pattern, $full)) {
            return true;
        }
        if (preg_match('~\(\?<?!|\[\^~', $this->pattern)) { // a pattern that excludes something would match one of the other names
            return false;
        }
        $names = [$metadata->getName(), $signature, $metadata->getFeature()];
        // names of classes contain backslashes, which mean something else in a pattern
        $isClass = str_contains($this->method, '\\');
        return array_any($names, fn(string $name) => preg_match($this->pattern, $name) || $isClass && stripos($name, $this->method) !== false);
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Internal\Config;

/** Accepts a strict subset, anything else is left to the slower symfony/yaml. */
final class SimpleYaml
{
    private const string LINE = <<<'REGEX'
        ~^(?<indent>\ *)(?<dash>-(?:\ |$))?
        (?:(?<key>[a-z_\\][\w\\.-]*):(?:\ +|$))?
        (?:
            (?<number>0|[1-9]\d{0,17})
            |\[\]|\{\}
            |\[(?<list>[a-z_\\][\w\\/.*-]*(?:,\ [a-z_\\][\w\\/.*-]*)*)\]
            |'(?<single>[^'\\]*)'
            |"(?<double>[^"\\]*)"
            |(?<plain>[1-9]\d*[KMG]|(?:[a-z_\\/]|\.\.?/)(?:[\w\\/.*?@=+&\~()|-]|:(?=[\w\\/])|\ (?=[^\ \#]))*)
        )?
        (?:\ +\#.*|\ *)$~xiD
        REGEX;

    /** @var list<array{int, bool, string|null, mixed, bool}> */
    private array $lines = [];

    private int $position = 0;

    /** @return array<int|string, mixed>|null */
    public static function parse(string $yaml): ?array
    {
        $parser = new self();
        if (!$parser->read($yaml)) {
            return null;
        }
        $config = $parser->block(0);
        return $config && $parser->position === count($parser->lines) ? $config : null;
    }

    private function read(string $yaml): bool
    {
        if (preg_match('~[^\n\x20-\x7e]~', $yaml)) {
            return false;
        }
        foreach (explode("\n", $yaml) as $line) {
            $text = ltrim($line, ' ');
            if ($text === '' || $text[0] === '#') {
                continue;
            }
            if (!preg_match(self::LINE, $line, $match, PREG_UNMATCHED_AS_NULL)) {
                return false;
            }
            $value = match (true) {
                $match['number'] !== null => (int) $match['number'],
                $match['single'] !== null => $match['single'],
                $match['double'] !== null => $match['double'],
                $match['plain'] !== null => $match['plain'],
                $match['list'] !== null => explode(', ', $match['list']),
                default => preg_match('~(?:: |- )\s*(?:\[\]|\{\})~', $line) ? [] : null,
            };
            $isReserved = static fn(?string $text) => $text !== null && in_array(strtolower($text), ['true', 'false', 'null'], true);
            if ($isReserved($match['key']) || (is_array($value) && array_any($value, $isReserved)) || ($match['key'] === null && $match['dash'] === null)) {
                return false;
            }
            if ($isReserved($match['plain'])) {
                if ($value !== 'true' && $value !== 'false') {
                    return false;
                }
                $value = $value === 'true';
            }
            $this->lines[] = [strlen($match['indent']), $match['dash'] !== null, $match['key'], $value, $value !== null];
        }
        return true;
    }

    /** @return array<int|string, mixed>|null */
    private function block(int $indent): ?array
    {
        $values = [];
        $isList = $this->lines[$this->position][1] ?? false;
        while (($line = $this->lines[$this->position] ?? null) && $line[0] === $indent) {
            [, $isEntry, $key, $value, $hasValue] = $line;
            if ($isEntry !== $isList) {
                return null;
            }
            if ($isEntry && $key !== null) {
                $this->lines[$this->position] = [$indent + 2, false, $key, $value, $hasValue];
                $value = $this->block($indent + 2);
                $hasValue = true;
            } else {
                $this->position++;
                $next = $this->lines[$this->position][0] ?? 0;
                if ($next > $indent) {
                    $value = $hasValue ? null : $this->block($next);
                    $hasValue = true;
                }
            }
            if ($hasValue && $value === null) {
                return null;
            }
            if ($key === null || $isList) {
                $values[] = $value;
            } elseif (array_key_exists($key, $values)) {
                return null;
            } else {
                $values[$key] = $value;
            }
        }
        return ($this->lines[$this->position][0] ?? 0) > $indent ? null : $values;
    }
}

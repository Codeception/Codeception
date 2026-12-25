<?php

declare(strict_types=1);

namespace Codeception\Lib;

use Codeception\Exception\TestParseException;
use Codeception\Internal\Attributes;
use Codeception\Internal\Files;
use Codeception\Internal\Terminated;
use Codeception\Scenario;
use Codeception\Step\Action;
use Codeception\Step\Comment;
use Codeception\Test\Metadata;

class Parser
{
    private const array COMMENTS = [
        'comment' => '', 'expect' => 'I expect ', 'expectTo' => 'I expect to ', 'amGoingTo' => 'I am going to ',
        'am' => 'As a ', 'lookForwardTo' => 'So that I ',
    ];

    public function __construct(protected Scenario $scenario, protected Metadata $metadata)
    {
    }

    public function parseFeature(string $code): void
    {
        if (($feature = self::findFeature($code)) !== null) {
            $this->scenario->setFeature($feature);
        }
    }

    public function parseScenarioOptions(string $code): void
    {
        if (!str_contains($code, '@')) {
            return;
        }
        $comments = array_filter(self::tokenize($code), static fn(\PhpToken $token) => $token->is([T_COMMENT, T_DOC_COMMENT]));
        $this->metadata->setParams(Attributes::fromComment(implode("\n", $comments)));
    }

    private static function findFeature(string $code): ?string
    {
        if (!str_contains($code, 'wantTo')) {
            return null;
        }
        if (preg_match('~#|//|/\*~', $code)) {
            $code = implode('', array_map(static fn(\PhpToken $token) => $token->is([T_COMMENT, T_DOC_COMMENT]) ? '' : $token->text, self::tokenize($code)));
        }
        return preg_match('~\$I->wantTo(Test)?\(\s*([\'"])((?:\\\\.|(?!\2).)*)\2\s*\)~s', $code, $match) ? ($match[1] ? 'test ' : '') . $match[3] : null;
    }

    /** @return \PhpToken[] */
    private static function tokenize(string $code): array
    {
        return \PhpToken::tokenize(str_contains($code, '<?php') ? $code : "<?php $code");
    }

    public function parseSteps(string $code): void
    {
        $tokens = array_values(array_filter(self::tokenize($code), static fn(\PhpToken $token) => !$token->isIgnorable()));
        $friends = [];
        $depth = 0;
        foreach ($tokens as $i => $token) {
            $depth += match ($token->text) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            if ($token->text === ')' && $friends && end($friends) === $depth) {
                array_pop($friends);
                $this->scenario->addStep(new Comment('back to me'));
            }
            if (!$token->is(T_OBJECT_OPERATOR) || ($tokens[$i + 2]->text ?? '') !== '(') {
                continue;
            }
            $method = $tokens[$i + 1]->text;
            if ($method === 'does') {
                $friends[] = $depth;
                $this->scenario->addStep(new Comment(ltrim($tokens[$i - 1]->text, '$)') . ' does'));
            } elseif ($tokens[$i - 1]->text === '$I' && !str_starts_with($method, 'wantTo')) {
                $arguments = self::arguments(array_slice($tokens, $i + 3));
                $this->scenario->addStep(isset(self::COMMENTS[$method])
                    ? new Comment(self::COMMENTS[$method] . implode(', ', $arguments))
                    : new Action($method, $arguments));
            }
        }
    }

    /**
     * @param \PhpToken[] $tokens
     * @return string[]
     */
    private static function arguments(array $tokens): array
    {
        $arguments = [];
        $argument = '';
        $end = $depth = 0;
        foreach ($tokens as $token) {
            $isEnd = $depth === 0 && in_array($token->text, [',', ')'], true);
            if ($isEnd && $argument !== '') {
                $arguments[] = preg_match('~^([\'"])((?:\\\\.|(?!\1).)*)\1$~s', $argument, $match) ? ($match[1] === '"' ? stripcslashes($match[2]) : strtr($match[2], ['\\\\' => '\\', "\\'" => "'"])) : $argument;
                $argument = '';
            }
            if ($isEnd && $token->text === ')') {
                break;
            }
            $depth += match ($token->text) {
                '(', '[', '{' => 1,
                ')', ']', '}' => -1,
                default => 0,
            };
            if (!$isEnd) {
                $argument .= ($argument !== '' && $token->pos > $end ? ' ' : '') . $token->text;
                $end = $token->pos + strlen($token->text);
            }
        }
        return $arguments;
    }

    public static function load(string $file): void
    {
        try {
            require_once $file;
        } catch (Terminated $e) {
            throw $e;
        } catch (\Throwable $e) {
            $isHere = realpath($e->getFile()) === realpath($file);
            $message = ($e instanceof \ParseError ? '' : '[' . $e::class . '] ') . $e->getMessage() . ($isHere ? '' : "\nin {$e->getFile()}:{$e->getLine()}");
            throw new TestParseException($file, $message, $isHere ? $e->getLine() : null, $e);
        }
    }

    /** @return list<string> */
    public static function getClassesFromFile(string $file): array
    {
        $code = self::read($file);
        return self::loadedClasses($code, $file) ?? self::tokenizedClasses($code);
    }

    private static function read(string $file): string
    {
        static $last = null, $code = '';
        if ($last !== $file) {
            $code = Files::read($file);
            $last = $file;
        }
        return $code;
    }

    public static function mayHaveTitles(string $file): bool
    {
        return str_contains(self::read($file), 'wantTo');
    }

    /** @return list<string>|null null if there may be others */
    private static function loadedClasses(string $code, string $file): ?array
    {
        $possible = preg_match_all('~(?<![:>$\\\\])\bclass(?:\s+(?!(?:extends|implements)\b)[a-z_\x80-\xff]|\s*(?:/|\#))~i', $code);
        $found = preg_match_all('~^\h*(?:(?:final|abstract|readonly)\h+)*class\h+([a-z_\x80-\xff][\w\x80-\xff]*)~mi', $code, $matches, PREG_OFFSET_CAPTURE);
        if ($possible !== $found) {
            return null;
        }
        if (!$found) {
            return [];
        }
        $possible = preg_match_all('~\bnamespace\b~i', $code);
        if ($possible !== preg_match_all('~^(?:<\?php\h+)?\h*namespace\h+([\w\x80-\xff\\\\]+)\h*;~mi', $code, $namespaces) || $possible > 1) {
            return null;
        }
        $namespace = $possible ? "{$namespaces[1][0]}\\" : '';
        $classes = [];
        foreach ($matches[1] as [$name, $offset]) {
            $class = $namespace . $name;
            $reflection = class_exists($class, false) ? new \ReflectionClass($class) : null;
            if (!$reflection || $reflection->getStartLine() !== substr_count($code, "\n", 0, $offset) + 1 || ($reflection->getFileName() !== $file && $reflection->getFileName() !== realpath($file))) {
                return null;
            }
            $classes[] = $class;
        }
        return $classes;
    }

    /** @return list<string> */
    private static function tokenizedClasses(string $code): array
    {
        $classes = [];
        $namespace = '';
        $tokens = \PhpToken::tokenize($code);
        $ids = array_column($tokens, 'id');
        $keywords = [...array_keys($ids, T_NAMESPACE, true), ...array_keys($ids, T_CLASS, true)];
        sort($keywords);
        foreach ($keywords as $i) {
            $isNamespace = $ids[$i] === T_NAMESPACE;
            do {
                $next = $tokens[++$i];
            } while ($next->isIgnorable());
            if ($isNamespace) {
                $namespace = $next->is([T_STRING, T_NAME_QUALIFIED]) ? "$next->text\\" : '';
            } elseif ($next->is(T_STRING)) {
                $classes[] = $namespace . $next->text;
            }
        }
        return $classes;
    }
}

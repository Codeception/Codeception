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
        $comments = array_filter(self::tokenize($code), static fn(\PhpToken $token) => $token->is([T_COMMENT, T_DOC_COMMENT]));
        $this->metadata->setParams(Attributes::fromComment(implode("\n", $comments)));
    }

    private static function findFeature(string $code): ?string
    {
        if (!str_contains($code, 'wantTo')) {
            return null;
        }
        $code = implode('', array_map(static fn(\PhpToken $token) => $token->is([T_COMMENT, T_DOC_COMMENT]) ? '' : $token->text, self::tokenize($code)));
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
            throw new TestParseException($e->getFile(), $e->getMessage(), $e->getLine());
        }
    }

    /** @return list<string> */
    public static function getClassesFromFile(string $file): array
    {
        $code = Files::read($file);
        if (!preg_match('~\bclass\b~i', $code)) {
            return [];
        }
        $classes = [];
        $namespace = '';
        $tokens = array_values(array_filter(\PhpToken::tokenize($code), static fn(\PhpToken $token) => !$token->isIgnorable()));
        foreach ($tokens as $i => $token) {
            if ($token->is(T_NAMESPACE)) {
                $next = $tokens[$i + 1];
                $namespace = $next->is([T_STRING, T_NAME_QUALIFIED]) ? "$next->text\\" : '';
            } elseif ($token->is(T_CLASS) && $tokens[$i + 1]->is(T_STRING)) {
                $classes[] = $namespace . $tokens[$i + 1]->text;
            }
        }
        return $classes;
    }
}

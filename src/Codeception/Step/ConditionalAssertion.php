<?php

declare(strict_types=1);

namespace Codeception\Step;

use Codeception\Exception\ConditionalAssertionFailed;
use Codeception\Internal\PhpUnit;
use Codeception\Lib\ModuleContainer;
use Codeception\Util\Template;

class ConditionalAssertion extends Assertion implements GeneratedStep
{
    public function run(?ModuleContainer $container = null)
    {
        try {
            return parent::run($container);
        } catch (\Exception $failure) {
            PhpUnit::isFailedAssertion($failure) || throw $failure;
            throw new ConditionalAssertionFailed($failure->getMessage(), 0, $failure);
        }
    }

    public function getAction(): string
    {
        return self::conditional($this->action);
    }

    private static function conditional(string $action): string
    {
        return preg_replace(['~^see(?![a-z])~', '~^dontSee(?![a-z])~'], ['canSee', 'cantSee'], $action) ?? $action;
    }

    public static function getTemplate(Template $template): ?Template
    {
        $action = $template->getVar('action');
        $conditional = self::conditional($action);

        return $conditional === $action ? null : $template
            ->place('doc', "* [!] Conditional assertion: the test won't be stopped on failure\n     " . $template->getVar('doc'))
            ->place('action', $conditional)
            ->place('return_type', $template->getVar('return_type') === ': void' ? ': void' : '')
            ->place('step', 'ConditionalAssertion');
    }
}

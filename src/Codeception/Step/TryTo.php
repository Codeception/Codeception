<?php

declare(strict_types=1);

namespace Codeception\Step;

use Codeception\Lib\ModuleContainer;
use Codeception\Util\Template;

class TryTo extends Assertion implements GeneratedStep
{
    public function run(?ModuleContainer $container = null): bool
    {
        try {
            parent::run($container);
            return true;
        } catch (\Exception $e) {
            codecept_debug('Failed to perform: ' . $e->getMessage() . ', skipping...');
            return false;
        }
    }

    public static function getTemplate(Template $template): ?Template
    {
        $action = $template->getVar('action');
        $tags = preg_replace('~\n\h*\*\h*@(?:return|(?:phpstan|psalm)-(?:return|assert))\b(?:(?!\n\h*\*\h*@).)*~s', '', (string) $template->getVar('tags'));

        return $action === '' || preg_match('~^(?:am|have|wait|grab)~', $action) ? null : $template
            ->place('doc', "* [!] Test won't be stopped on fail. Returns whether the action succeeded$tags")
            ->place('action', 'tryTo' . ucfirst($action))
            ->place('return_type', ': bool')
            ->place('return', 'return ')
            ->place('step', 'TryTo');
    }
}

<?php

declare(strict_types=1);

namespace Codeception\Step;

use Codeception\Lib\ModuleContainer;
use Codeception\Util\Template;

class Retry extends Assertion implements GeneratedStep
{
    public function __construct(string $action, array $arguments, private readonly int $retries, private readonly int $interval)
    {
        parent::__construct($action, $arguments);
    }

    public function run(?ModuleContainer $container = null)
    {
        for ($attempt = 1, $interval = $this->interval;; $attempt++, $interval *= 2) {
            try {
                return parent::run($container);
            } catch (\Exception $e) {
                if ($attempt > $this->retries) {
                    throw $e;
                }
                codecept_debug("Retrying #$attempt in {$interval}ms");
                usleep($interval * 1000);
            }
        }
    }

    public static function getTemplate(Template $template): ?Template
    {
        $action = $template->getVar('action');

        return preg_match('~^(?:am|have|wait)~', $action) ? null : $template
            ->place('doc', '* Executes the action and retries on failure, see $I->retry()' . $template->getVar('tags'))
            ->place('action', 'retry' . ucfirst($action))
            ->place('extra', ', $this->retryNum, $this->retryInterval')
            ->place('step', 'Retry');
    }
}

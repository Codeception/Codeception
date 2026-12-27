<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Event\StepEvent;
use Codeception\Exception\ConditionalAssertionFailed;
use Codeception\Internal\PhpUnit;
use Codeception\Step\Comment;
use Codeception\Step\Meta;
use Codeception\Test\Metadata;

class Scenario
{
    /** @var Step[] */
    private array $steps = [];

    private array $metaCall = [];

    private string|false|null $fileOfMethod = null;

    public function __construct(private TestInterface $test)
    {
    }

    public function runStep(Step $step): mixed
    {
        $this->locate($step);
        $this->steps[] = $step;
        $metadata = $this->test->getMetadata();
        ['dispatcher' => $dispatcher, 'modules' => $modules] = $metadata->servicesOfSteps();
        $dispatcher?->hasListeners(Events::STEP_BEFORE) && $dispatcher->dispatch(new StepEvent($this->test, $step), Events::STEP_BEFORE);
        try {
            $result = $step->run($modules);
        } catch (\Throwable $failure) {
            $original = $failure instanceof ConditionalAssertionFailed ? $failure->getPrevious() ?? $failure : $failure;
            $step->setFailure($original);
            $step->getMetaStep()?->setFailed(true);
            $dispatcher?->dispatch(new StepEvent($this->test, $step), Events::STEP_FAIL);
            if (!$failure instanceof ConditionalAssertionFailed) {
                throw $failure;
            }
            $metadata->addSoftFailure($original);
        } finally {
            $dispatcher?->hasListeners(Events::STEP_AFTER) && $dispatcher->dispatch(new StepEvent($this->test, $step), Events::STEP_AFTER);
        }

        return $result ?? null;
    }

    private function locate(Step $step): void
    {
        if ($step instanceof Meta) {
            return;
        }
        $test = $this->test->getMetadata()->getFilename();
        $caller = self::callerIn(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3)) ?? self::callerIn(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8));
        isset($caller['file'], $caller['line']) && $step->setLocation($caller['file'], $caller['line']);
        if (($caller['file'] ?? null) === $test) {
            return;
        }
        $previous = $this->steps ? $this->steps[array_key_last($this->steps)] : null;
        if (str_ends_with($test, '.feature')) {
            $step->setMetaStep($previous instanceof Meta ? $previous : $previous?->getMetaStep());
            return;
        }
        $files = [$test, $this->fileOfMethod ??= $this->test instanceof Test\Cest ? new \ReflectionMethod($this->test->getTestInstance(), $this->test->getTestMethod())->getFileName() : $test];
        if (in_array($caller['file'] ?? null, $files, true)) {
            return;
        }
        foreach ([8, 0] as $limit) {
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, $limit) as $depth => $frame) {
                if (in_array($frame['file'] ?? null, $files, true)) {
                    $this->setMetaStep($step, debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, $depth + 1)[$depth], $previous);
                    return;
                }
            }
        }
    }

    private static function callerIn(array $trace): ?array
    {
        static $isOutside = [];
        foreach ($trace as $frame) {
            if (isset($frame['file']) && ($isOutside[$frame['file']] ??= !str_starts_with($frame['file'], __DIR__) && !str_contains($frame['file'], DIRECTORY_SEPARATOR . '_generated' . DIRECTORY_SEPARATOR))) {
                return $frame;
            }
        }
        return null;
    }

    /** @param array<string, mixed> $frame the call of a page object or step object in the file of the test */
    private function setMetaStep(Step $step, array $frame, ?Step $previous): void
    {
        $object = $frame['object'] ?? null;
        $class = $object ? $object::class : $frame['class'] ?? null;
        if ($class === null || $object instanceof Lib\Friend || ($object instanceof Actor && method_exists(Actor::class, $frame['function']))) {
            return;
        }
        $subject = $object instanceof Actor ? '' : $class;
        // values of sensitive parameters are wrapped in another object each time
        $arguments = array_map(static fn(mixed $argument) => $argument instanceof \SensitiveParameterValue ? $argument->getValue() : $argument, $frame['args'] ?? []);
        $call = [$subject, $frame['function'], $frame['line'], $arguments];
        try {
            $last = $call === $this->metaCall ? $previous?->getMetaStep() : null;
        } catch (\Error) { // recursive arrays
            $last = null;
        }
        $this->metaCall = $call;
        $step->setMetaStep($last ?? new Meta($frame['function'], $frame['args'] ?? [], $subject));
    }

    public function addStep(Step $step): void
    {
        $this->steps[] = $step;
    }

    /** @return Step[] */
    public function getSteps(): array
    {
        return $this->steps;
    }

    public function comment(string $comment): void
    {
        $this->runStep(new Comment($comment));
    }

    public function getFeature(): string
    {
        return $this->test->getMetadata()->getFeature();
    }

    public function setFeature(string $feature): void
    {
        $this->test->getMetadata()->setFeature($feature);
    }

    public function getText(): string
    {
        return $this->title() . "\n\n" . implode("\n", array_map(static fn(Step $step) => $step->getSentence(), $this->steps)) . "\n\n";
    }

    public function getHtml(): string
    {
        return '<h3>' . htmlspecialchars($this->title()) . '</h3>' . implode('', array_map(static fn(Step $step) => "{$step->getHtml()}<br/>", $this->steps));
    }

    private function title(): string
    {
        return 'I WANT TO ' . mb_strtoupper($this->getFeature());
    }

    public function current(?string $key = null)
    {
        return $this->test->getMetadata()->getCurrent($key);
    }

    public function getMetadata(): Metadata
    {
        return $this->test->getMetadata();
    }

    public function getGroups(): array
    {
        return $this->test->getMetadata()->getGroups();
    }

    public function skip(string $message = ''): never
    {
        throw PhpUnit::skipped($message);
    }

    public function incomplete(string $message = ''): never
    {
        throw PhpUnit::incomplete($message);
    }

    public function __clone()
    {
        $this->steps = [];
    }
}

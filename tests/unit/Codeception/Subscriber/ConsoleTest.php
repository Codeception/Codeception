<?php

declare(strict_types=1);

use Codeception\Event\StepEvent;
use Codeception\ResultAggregator;
use Codeception\Scenario;
use Codeception\Step\Action;
use Codeception\Step\Meta;
use Codeception\Subscriber\Console;
use Codeception\Test\Interfaces\ScenarioDriven;
use Codeception\Test\Metadata;
use Codeception\TestInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ConsoleTest extends \Codeception\PHPUnit\TestCase
{
    public function testBeforeStepWithSelfReferencingMetaStepArguments(): void
    {
        $test = new class('testDummy') extends \PHPUnit\Framework\TestCase implements TestInterface, ScenarioDriven {
            private ?Metadata $metadata = null;

            public function getMetadata(): Metadata
            {
                return $this->metadata ??= new Metadata();
            }

            public function getResultAggregator(): ResultAggregator
            {
                return new ResultAggregator();
            }

            public function getFeature(): ?string
            {
                return null;
            }

            public function getScenario(): Scenario
            {
                return new Scenario($this);
            }

            public function getScenarioText(string $format = 'text'): string
            {
                return '';
            }

            public function preload(): void
            {
            }

            public function getSourceCode(): string
            {
                return '';
            }

            public function testDummy(): void
            {
            }
        };

        $console = new Console([
            'steps' => true,
            'ansi' => false,
            'verbosity' => OutputInterface::VERBOSITY_QUIET,
        ]);

        $selfReferencing = new stdClass();
        $selfReferencing->self = $selfReferencing;

        // Two similar meta steps with self-referencing arguments used to
        // fatal with "Nesting level too deep" when compared with !=.
        foreach ([1, 2] as $i) {
            $metaStep = new Meta('foo', [$selfReferencing]);
            $metaStep->setPrefix('SomeHelper:');

            $step = new Action('amInPath', ['/']);
            $step->setMetaStep($metaStep);
            $console->beforeStep(new StepEvent($test, $step));

            $step = new Action('amInPath', ['/foo']);
            $step->setMetaStep($metaStep);
            $console->beforeStep(new StepEvent($test, $step));
        }

        $this->addToAssertionCount(1);
    }
}

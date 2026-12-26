<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Events;
use Codeception\Internal\ModuleHooks;
use Codeception\Lib\ModuleContainer;
use Codeception\Module;
use Codeception\Scenario;
use Codeception\Step;
use Codeception\Step\Action;
use Codeception\Step\Comment;
use Codeception\Step\ConditionalAssertion;
use Codeception\Step\Executor;
use Codeception\Test\Cept;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Tests\Support\UnitTestCase;

final class ScenarioTest extends UnitTestCase
{
    /** @var string[] */
    private array $log = [];

    private function scenario(?ModuleContainer $modules = null): Scenario
    {
        $dispatcher = new EventDispatcher();
        foreach ([Events::STEP_BEFORE, Events::STEP_FAIL, Events::STEP_AFTER] as $name) {
            $dispatcher->addListener($name, function ($event) use ($name): void {
                $this->log[] = "$name {$event->getStep()->getAction()}";
            });
        }
        $test = new Cept('Shop', $this->write('ShopCept.php'));
        $test->getMetadata()->setServices(array_filter(['dispatcher' => $dispatcher, 'modules' => $modules]));
        return $test->getScenario();
    }

    public function testDescribesItself(): void
    {
        $scenario = $this->scenario();
        $scenario->setFeature('buy <books>');
        $scenario->addStep(new Action('amOnPage', ['/']));
        $scenario->addStep(new Comment('just looking'));
        $scenario->addStep(new Action('dontSee', ['x']));
        self::assertSame("I WANT TO BUY <BOOKS>\n\nI am on page \"/\"\njust looking\nI don't see \"x\"\n\n", $scenario->getText());
        self::assertStringStartsWith('<h3>I WANT TO BUY &lt;BOOKS&gt;</h3>I am on page ', $scenario->getHtml());
        self::assertSame([], (clone $scenario)->getSteps());
    }

    public function testRunsSteps(): void
    {
        $scenario = $this->scenario();
        self::assertSame(5, $scenario->runStep(new Executor(static fn() => 5)));
        self::assertSame(['step.before execute callable function', 'step.after execute callable function'], $this->log);
        [$step] = $scenario->getSteps();
        self::assertSame([codecept_relative_path(__FILE__), false], [$step->getFilePath(), $step->hasFailed()]);
    }

    public function testStepsOfOneCallShareAParent(): void
    {
        $scenario = $this->scenario();
        $scenario->getMetadata()->setFilename(__FILE__);
        $page = new (require $this->write('LoginPage.php', '<?php return new class {
            function login($scenario, #[SensitiveParameter] string $password) { foreach (["fill", "click"] as $step) { $scenario->runStep(new Codeception\Step\Comment($step)); } }
        };'));
        $page->login($scenario, 'secret');
        [$first, $second] = $scenario->getSteps();
        self::assertStringNotContainsString('secret', (string) $first->getMetaStep());
        self::assertSame($first->getMetaStep(), $second->getMetaStep());
    }

    #[TestWith([1])]
    #[TestWith([20])]
    public function testFindsCallsOfPagesAtAnyDepth(int $depth): void
    {
        $scenario = $this->scenario();
        $scenario->getMetadata()->setFilename(__FILE__);
        $page = new (require $this->write('DeepPage.php', '<?php return new class {
            function open($scenario, int $depth) { $depth ? $this->open($scenario, $depth - 1) : $scenario->runStep(new Codeception\Step\Comment("x")); }
        };'));
        $page->open($scenario, $depth);
        [$step] = $scenario->getSteps();
        self::assertSame(['open', $scenario, $depth], [$step->getMetaStep()?->getAction(), ...$step->getMetaStep()?->getArguments() ?? []]);
        self::assertStringEndsWith('DeepPage.php', (string) $step->getFilePath());
    }

    public function testRecordsFailures(): void
    {
        $scenario = $this->scenario();
        try {
            $scenario->runStep($step = new Executor(static fn() => throw new \RuntimeException('no')));
            self::fail('The failure should stop the test');
        } catch (\RuntimeException $e) {
            self::assertSame([$e, true], [$step->failure, $step->hasFailed()]);
        }
        self::assertSame(['step.before', 'step.fail', 'step.after'], array_map(static fn(string $entry) => strtok($entry, ' '), $this->log));
    }

    public function testConditionalFailuresDontStopTheTest(): void
    {
        $modules = self::container();
        $modules->create('\\' . LoggingModule::class);
        $scenario = $this->scenario($modules);
        $scenario->getMetadata()->getDispatcher()->addSubscriber(new ModuleHooks($modules));
        self::assertNull($scenario->runStep(new ConditionalAssertion('seeNothing')));
        self::assertCount(1, $scenario->getMetadata()->softFailures);
        self::assertTrue($scenario->getSteps()[0]->hasFailed());
        self::assertSame(['before', 'seeNothing', 'after'], LoggingModule::$log);
    }

    public function testTellsWhatIsRunning(): void
    {
        $scenario = $this->scenario();
        $scenario->getMetadata()->setCurrent(['env' => 'chrome', 'suite' => 'Web']);
        $scenario->getMetadata()->setGroups(['fast']);
        self::assertSame(['chrome', null, 'Shop', ['fast']], [$scenario->current('env'), $scenario->current('other'), $scenario->current('name'), $scenario->getGroups()]);
        self::assertSame(['env' => 'chrome', 'suite' => 'Web'], $scenario->current());
    }

    #[TestWith(['skip', \PHPUnit\Framework\SkippedWithMessageException::class])]
    #[TestWith(['incomplete', \PHPUnit\Framework\IncompleteTestError::class])]
    public function testStopsTheTest(string $method, string $class): void
    {
        try {
            $this->scenario()->$method('later');
            self::fail('The test should be stopped');
        } catch (\PHPUnit\Framework\Exception $e) {
            self::assertSame([$class, 'later'], [$e::class, $e->getMessage()]);
        }
    }
}

final class LoggingModule extends Module
{
    /** @var string[] */
    public static array $log = [];

    public function _beforeStep(Step $step): void
    {
        self::$log = ['before'];
    }

    public function _afterStep(Step $step): void
    {
        self::$log[] = 'after';
    }

    public function seeNothing(): void
    {
        self::$log[] = 'seeNothing';
        $this->fail('something');
    }
}

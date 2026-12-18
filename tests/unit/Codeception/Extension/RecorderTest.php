<?php

declare(strict_types=1);

namespace Codeception\Extension;

use Codeception\Event\TestEvent;
use Codeception\Test\Cest;
use Codeception\Test\Loader\Cest as CestLoader;
use Codeception\Test\Unit;
use ReflectionClass;
use ReflectionMethod;

final class RecorderTest extends Unit
{
    public function testExamplesAreRecordedSeparately(): void
    {
        $loader = new CestLoader();
        $loader->loadTests(codecept_data_dir('SimpleWithExamplesCest.php'));
        $events = array_map(fn (Cest $test): TestEvent => new TestEvent($test), $loader->getTests());

        $this->assertSame(
            [
                'SimpleWithExamplesCest.php_helloWorld_0',
                'SimpleWithExamplesCest.php_helloWorld_1',
                'SimpleWithExamplesCest.php_helloWorld_2',
            ],
            array_map(fn (TestEvent $event): string => $this->callRecorder('getTestName', $event), $events)
        );
        $this->assertSame(
            [
                'helloWorld | &quot;foo&quot;,&quot;bar&quot;',
                'helloWorld | 1,2',
                'helloWorld | true,false',
            ],
            array_map(fn (TestEvent $event): string => $this->callRecorder('getTestLabel', $event), $events)
        );
    }

    public function testTestWithoutExamplesKeepsItsName(): void
    {
        require_once codecept_data_dir('SimpleWithExamplesCest.php');
        $event = new TestEvent(new Cest(new \SimpleWithExamplesCest(), 'helloWorld', 'SimpleWithExamplesCest.php'));

        $this->assertSame('SimpleWithExamplesCest.php_helloWorld', $this->callRecorder('getTestName', $event));
        $this->assertSame('helloWorld', $this->callRecorder('getTestLabel', $event));
    }

    public function testNamedDataSetsDifferingInReplacedCharactersAreRecordedSeparately(): void
    {
        require_once codecept_data_dir('SimpleWithExamplesCest.php');
        $names = array_map(function (string $index): string {
            $test = new Cest(new \SimpleWithExamplesCest(), 'helloWorld', 'SimpleWithExamplesCest.php');
            $test->getMetadata()->setIndex($index);

            return $this->callRecorder('getTestName', new TestEvent($test));
        }, ['foo_bar', 'foo bar', 'foo/bar']);

        $this->assertSame('SimpleWithExamplesCest.php_helloWorld_foo_bar', $names[0]);
        $this->assertCount(3, array_unique($names));
    }

    private function callRecorder(string $method, TestEvent $event): string
    {
        $recorder = (new ReflectionClass(Recorder::class))->newInstanceWithoutConstructor();

        return (new ReflectionMethod($recorder, $method))->invoke($recorder, $event);
    }
}

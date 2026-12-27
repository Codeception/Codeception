<?php

declare(strict_types=1);

use Tests\Support\CodeTester;
use Codeception\Attribute\DataProvider;
use Codeception\Attribute\Group;
use Codeception\PHPUnit\TestCase;
use Codeception\ResultAggregator;
use Codeception\SuiteManager;
use Codeception\Test\Descriptor;
use Symfony\Component\EventDispatcher\EventDispatcher;

if (!defined('PHPUNIT_TESTSUITE')) {
    define('PHPUNIT_TESTSUITE', true);
}

#[Group('core')]
final class SuiteManagerTest extends TestCase
{
    protected SuiteManager $suiteman;

    protected EventDispatcher $dispatcher;

    public function _setUp()
    {
        $this->dispatcher = new EventDispatcher();
        $settings = \Codeception\Configuration::$defaultSuiteSettings;
        $settings['actor'] = CodeTester::class;
        $this->suiteman = new SuiteManager($this->dispatcher, 'suite', $settings, []);
    }

    #[Group('core')]
    public function testRun()
    {
        $events = [];
        $eventListener = function ($event, $eventName) use (&$events) {
            $events[] = $eventName;
        };
        $this->dispatcher->addListener('suite.before', $eventListener);
        $this->dispatcher->addListener('suite.after', $eventListener);

        $this->suiteman->run(new ResultAggregator());
        $this->assertSame($events, ['suite.before', 'suite.after']);
    }

    #[Group('core')]
    public function testFewTests()
    {
        $file = \Codeception\Configuration::dataDir() . 'SimpleCest.php';

        $this->suiteman->loadTests($file);
        $this->assertSame(2, $this->suiteman->getSuite()->getTestCount());

        $file = \Codeception\Configuration::dataDir() . 'SimpleWithNoClassCest.php';
        $this->suiteman->loadTests($file);
        $this->assertSame(3, $this->suiteman->getSuite()->getTestCount());
    }

    /**
     * When running multiple environments, getClassesFromFile() method in SuiteManager is called once for each env.
     * See \Codeception\Codecept::runSuite() - for each env new SuiteManager is created and tests loaded.
     * Make sure that calling getClassesFromFile() multiple times will always return the same classes.
     */
    #[Group('core')]
    public function testAddCestWithEnv()
    {
        $file = \Codeception\Configuration::dataDir() . 'SimpleNamespacedTest.php';
        $this->suiteman->loadTests($file);
        $this->assertSame(3, $this->suiteman->getSuite()->getTestCount());
        $newSuiteMan = new SuiteManager(
            $this->dispatcher,
            'suite',
            \Codeception\Configuration::$defaultSuiteSettings,
            [],
        );
        $newSuiteMan->loadTests($file);
        $this->assertSame(3, $newSuiteMan->getSuite()->getTestCount());
    }

    public function testDependencyResolution()
    {
        $this->suiteman->loadTests(codecept_data_dir() . 'SimpleWithDependencyInjectionCest.php');
        $this->assertSame(3, $this->suiteman->getSuite()->getTestCount());
    }

    public function testGroupEventsAreFired()
    {
        $events = [];
        $eventListener = function ($event, $eventName) use (&$events) {
            $events[] = $eventName;
        };
        $this->dispatcher->addListener('test.before', $eventListener);
        $this->dispatcher->addListener('test.before.admin', $eventListener);
        $this->dispatcher->addListener('test.after', $eventListener);
        $this->dispatcher->addListener('test.after.admin', $eventListener);

        $this->suiteman->loadTests(codecept_data_dir() . 'SimpleAdminGroupCest.php');
        $this->suiteman->run(new ResultAggregator());
        $this->assertContains('test.before', $events);
        $this->assertContains('test.before.admin', $events);
        $this->assertContains('test.after', $events);
        $this->assertContains('test.after.admin', $events);
    }

    /**
     * @param string[] $expectedTests
     */
    #[DataProvider('shardsWithDependencies')]
    public function testDependenciesFromOtherShardsAreAdded(string $shard, array $expectedTests, ?string $filter = null)
    {
        $settings = \Codeception\Configuration::$defaultSuiteSettings;
        $settings['actor'] = CodeTester::class;
        $settings['path'] = codecept_data_dir('shard_dependencies');
        $settings['shard'] = $shard;
        $suiteManager = new SuiteManager($this->dispatcher, 'suite', $settings, ['filter' => $filter]);
        $suiteManager->loadTests();

        $signatures = array_map(Descriptor::getTestSignature(...), $suiteManager->getSuite()->getTests());
        $this->assertSame(
            $expectedTests,
            str_replace('Codeception\Test\ShardDependencies\\', '', $signatures)
        );
    }

    /**
     * The shards are made of: ArticleCept, CommentCept, CircularCest:first, CircularCest:second,
     * LoginCest:register, LoginCest:login (user), LoginCest:login (admin), LoginCest:independent,
     * ProfileCest:editProfile, ProfileCest:viewProfile
     */
    public static function shardsWithDependencies(): array
    {
        return [
            'no dependencies'        => ['1/10', ['ArticleCept']],
            'Cept'                   => ['2/10', ['ArticleCept', 'CommentCept']],
            'circular dependency'    => ['3/10', ['CircularCest:second', 'CircularCest:first']],
            'same class'             => ['6/10', ['LoginCest:register', 'LoginCest:login']],
            'indirect dependency'    => [
                '9/10',
                ['LoginCest:register', 'LoginCest:login', 'LoginCest:login', 'ProfileCest:editProfile'],
            ],
            'unknown dependency'     => ['10/10', ['ProfileCest:viewProfile']],
            'part of the examples'   => [
                '3/4',
                [
                    'LoginCest:register',
                    'LoginCest:login',
                    'LoginCest:login',
                    'LoginCest:independent',
                    'ProfileCest:editProfile',
                ],
            ],
            'dependent filtered out' => ['9/10', [], 'viewProfile'],
            'dependency filtered out' => ['9/10', ['ProfileCest:editProfile'], 'editProfile'],
        ];
    }
}

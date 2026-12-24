<?php

declare(strict_types=1);

use Codeception\Attribute\ExampleRow;
use Codeception\Example;
use Codeception\Scenario;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Runner\Version as PHPUnitVersion;
use Tests\Support\CliTester;

final class OrderCest
{
    public function checkOneFile(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order LoadingOrderCept.php');
        $I->expect('global bootstrap, initialization, beforeSuite, before, bootstrap(B), test(T), after, afterSuite');
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->seeFileContentsEqual("BIB([ST])");
    }

    public function checkForFails(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order FailedCept.php --no-exit');
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->expect('global bootstrap, initialization, beforeSuite, before, bootstrap, test, fail, after, afterSuite');
        $I->seeFileContentsEqual("BIB([STF])");
    }

    public function checkForCanCantFails(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order CanCantFailCept.php --no-exit');
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->expect(
            'global bootstrap, initialization, beforeSuite, before, bootstrap, test,'
            . ' test, fail, after, afterSuite'
        );
        $I->seeFileContentsEqual("BIB([STTF])");
    }

    public function checkForCanCantFailsInCest(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order CanCantFailCest.php --no-ansi --no-exit');
        $I->seeInShellOutput('x CanCantFailCest: Test one [F]');
        $I->seeInShellOutput('x CanCantFailCest: Test two [F]');
        $I->dontSeeInShellOutput('+ CanCantFailCest: One');
        $I->dontSeeInShellOutput('+ CanCantFailCest: Two');
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->expect(
            'global bootstrap, initialization, beforeSuite, before, bootstrap, test,'
            . ' test, fail, test, test, fail, after, afterSuite'
        );
        $I->seeFileContentsEqual("BIB([TTF][TTF])");
    }

    public function checkForCanCantFailsInTest(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order CanCantFailTest.php --no-ansi --no-exit');
        $I->seeInShellOutput('x CanCantFailTest: One');
        $I->seeInShellOutput('x CanCantFailTest: Two');
        $I->dontSeeInShellOutput('+ CanCantFailTest: One');
        $I->dontSeeInShellOutput('+ CanCantFailTest: Two');
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->expect(
            'global bootstrap, initialization, beforeSuite, before, bootstrap, test,'
            . ' test, fail, test, test, fail, after, afterSuite'
        );
        $I->seeFileContentsEqual("BIB([TTF][TTF])");
    }

    public function checkSimpleFiles(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order --no-exit --group simple');
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->seeFileContentsEqual("BIBP([ST][STTF][STF][ST])");
    }

    public function checkCestOrder(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run tests/order/ReorderCest.php --no-exit');
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->seeFileContentsEqual("BIB([0123456])");
    }

    public function checkFailingCestOrder(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run tests/order/FailedCest.php --no-exit -vvv');
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->seeFileContentsEqual("BIB([a%F])");
    }

    public function checkErroringCestOrder(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run tests/order/ErrorCest.php --no-exit -vvv');
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->seeFileContentsEqual("BIB([a%F])");
    }

    public function checkCodeceptionTest(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order CodeTest.php --no-exit');
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->expect('
            global bootstrap,
            initialization,
            beforeSuite,
            beforeClass,
            @beforeClass,
            bootstrap,
            before,
            @before
            test,
            after,
            @after,
            afterSuite,
            afterClass,
            @afterClass');
        $I->seeFileContentsEqual("BIB({{[<C>]}})");
    }

    public function checkAfterBeforeClassInTests(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order BeforeAfterClassTest.php');
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->seeInThisFile('BIB({[1][2]})');
    }

    public function checkAfterBeforeClassInTestWithDataProvider(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order BeforeAfterClassWithDataProviderTest.php');
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->seeInThisFile('BIB({[A][B][C]})');
    }

    #[ExampleRow('BeforeAfterClassTest.php:testTwo', 'BIB({[2]})')]
    #[ExampleRow('BeforeAfterClassTest.php --filter testTwo', 'BIB({[2]})')]
    #[ExampleRow('BeforeAfterClassTest.php --shard 2/2', 'BIB({[2]})')]
    #[ExampleRow('BeforeAfterClassWithDataProviderTest.php:testAbc#1', 'BIB({[B]})')]
    #[ExampleRow('BeforeAfterClassWithDataProviderTest.php:testAbc#1-2', 'BIB({[B][C]})')]
    public function checkAfterBeforeClassWhenFirstTestIsFilteredOut(CliTester $I, Example $example)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order ' . $example[0]);
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->seeFileContentsEqual($example[1]);
    }

    public function checkBootstrapIsLoadedBeforeTests(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order ParsedLoadedTest.php');
        $I->seeFileFound('order.txt', 'tests/_output');
        # Module before and after hooks are executed for unit tests now
        $I->seeInThisFile('BIBP([T])');
    }

    public function checkAfterBeforeHooksAreExecutedOnlyOnce(CliTester $I)
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run math,order,scenario,skipped :BeforeAfterClassTest');
        $I->seeFileFound('order.txt', 'tests/_output');
        $I->seeInThisFile('BIBP({[1][2]})');
    }

    public function checkUnitSetUpTearDownWithoutParent(CliTester $I): void
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order SetUpTearDownWithoutParentTest.php');
        $I->seeFileFound('order.txt', 'tests/_output');

        // Markers inside BIB([...]): i=_inject, b=_before, <=#[Before], s=setUp, T=test, t=tearDown, >=#[After], a=_after
        // PHPUnit 9 ignores #[Before] and #[After] attributes, omitting < and >
        $expected = version_compare(PHPUnitVersion::series(), '10.0', '>=')
            ? 'BIB([ib<sTt>a])'
            : 'BIB([ibsTta])';
        $I->seeFileContentsEqual($expected);
    }

    public function checkUnitSetUpTearDownWithPriority(CliTester $I, Scenario $scenario): void
    {
        if (!method_exists(Before::class, '__construct')) {
            $scenario->skip('PHPUnit Before/After attributes do not support priority in this version');
        }

        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order SetUpTearDownWithPriorityTest.php');
        $I->seeFileFound('order.txt', 'tests/_output');

        // Markers inside BIB([...]): i=_inject, b=_before, <=#[Before(100)], s=setUp, T=test, t=tearDown, >=#[After(-100)], a=_after
        $I->seeFileContentsEqual('BIB([ib<sTt>a])');
    }

    public function checkUnitSetUpTearDownWithParent(CliTester $I): void
    {
        $I->amInPath('tests/data/sandbox');
        $I->executeCommand('run order SetUpTearDownWithParentTest.php');
        $I->seeFileFound('order.txt', 'tests/_output');

        // Calling parent::setUp() and parent::tearDown() must not run i, b, or a twice
        $I->seeFileContentsEqual('BIB([ibsTta])');
    }
}

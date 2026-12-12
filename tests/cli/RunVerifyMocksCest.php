<?php

declare(strict_types=1);

use Tests\Support\CliTester;

final class RunVerifyMocksCest
{
    private const EXPECTATION_FAILED = 'PHPUnit\Framework\ExpectationFailedException';

    /**
     * Unmet `call` expectation, the message changed in PHPUnit 13.
     */
    private const UNMET_CALL_MESSAGE = '(Expectation failed for method name is [^<]*call|::call\(\) was expected to be invoked)';

    public function _before(CliTester $I): void
    {
        $I->amInPath('tests/data/verify_mocks');
    }

    public function unmetExpectationsFail(CliTester $I): void
    {
        $I->executeCommand('run --xml', false);
        $I->seeFileFound('report.xml', 'tests/_output');

        $this->seeFailure($I, 'cestUnmet');
        $this->seeFailure($I, 'cestUnmetFromBefore');
        $this->seeFailure($I, 'CeptUnmet');
        $this->seeFailure($I, 'testUnitUnmet');
        $this->seeFailure($I, 'testUnitUnmetFromSetUp');
        $this->seeFailure($I, 'testUnitThisMakeUnmet');
        $this->seeFailure($I, 'verify mocks: gherkin unmet');
    }

    public function metExpectationsPassAndCountAnAssertion(CliTester $I): void
    {
        $I->executeCommand('run --xml', false);
        $I->seeFileFound('report.xml', 'tests/_output');

        foreach (
            [
                'cestMet',
                'cestMetReportedTwice',
                'cestMetFromBefore',
                'cestMetUsedInAfter',
                'CeptMet',
                'testUnitMet',
                'testUnitMetReportedTwice',
                'testUnitMetFromSetUp',
                'testUnitThisMakeMet',
                'verify mocks: gherkin met',
            ] as $name
        ) {
            $I->seeThisFileMatches('/<testcase name="' . preg_quote($name, '/') . '"[^>]*assertions="1"[^>]*\/>/');
        }
    }

    public function pureStubsDoNotCountAssertions(CliTester $I): void
    {
        $I->executeCommand('run --xml', false);
        $I->seeFileFound('report.xml', 'tests/_output');

        foreach (['cestPureStub', 'CeptPureStub', 'testUnitPureStub', 'verify mocks: gherkin pure stub'] as $name) {
            $I->seeThisFileMatches(
                '/<testcase name="' . preg_quote($name, '/') . '"[^>]*assertions="0"[^>]*>\s*<error>Useless Test<\/error>/'
            );
        }
    }

    public function verificationIsSkippedIfTheTestThrows(CliTester $I): void
    {
        $I->executeCommand('run --xml', false);
        $I->seeFileFound('report.xml', 'tests/_output');

        foreach (
            [
                'cestThrows'                   => 'original cest error',
                'CeptThrows'                   => 'original cept error',
                'testUnitThrows'               => 'original unit error',
                'verify mocks: gherkin throws' => 'original gherkin error',
            ] as $name => $message
        ) {
            $I->seeThisFileMatches(
                '/<testcase name="' . preg_quote($name, '/') . '"[^>]*>\s*<error type="RuntimeException">[^<]*'
                . preg_quote($message, '/') . '/'
            );
        }
    }

    public function failedHookRunsForUnmetExpectation(CliTester $I): void
    {
        $I->executeCommand('run unit VerifyMocksCest:cestUnmet', false);
        $I->seeInShellOutput('[_failed hook of VerifyMocksCest]');
        $I->seeShellOutputMatches('/' . self::UNMET_CALL_MESSAGE . '/');
    }

    public function unmetExpectationsPassWhenDisabled(CliTester $I): void
    {
        $I->executeCommand('run --xml -o "settings: verify_mocks: false"', false);
        $I->seeFileFound('report.xml', 'tests/_output');

        // only mocks registered with a PHPUnit TestCase are verified
        $this->seeFailure($I, 'testUnitThisMakeUnmet');
        $I->seeThisFileMatches('/<testcase name="testUnitThisMakeMet"[^>]*assertions="1"[^>]*\/>/');

        foreach (
            [
                'cestUnmet',
                'cestMet',
                'cestUnmetFromBefore',
                'CeptUnmet',
                'CeptMet',
                'testUnitUnmet',
                'testUnitMet',
                'testUnitUnmetFromSetUp',
                'verify mocks: gherkin unmet',
                'verify mocks: gherkin met',
            ] as $name
        ) {
            $I->seeThisFileMatches(
                '/<testcase name="' . preg_quote($name, '/') . '"[^>]*assertions="0"[^>]*>\s*<error>Useless Test<\/error>/'
            );
        }
    }

    private function seeFailure(CliTester $I, string $name): void
    {
        $I->seeThisFileMatches(
            '/<testcase name="' . preg_quote($name, '/') . '"[^>]*>\s*<failure type="'
            . preg_quote(self::EXPECTATION_FAILED, '/') . '">[^<]*' . self::UNMET_CALL_MESSAGE . '/'
        );
    }
}

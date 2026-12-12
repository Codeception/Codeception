<?php

use Codeception\Attribute\Given;
use Codeception\Attribute\When;
use Codeception\Stub;
use Codeception\Stub\Expected;

/**
 * Inherited Methods
 * @method void wantToTest($text)
 * @method void wantTo($text)
 * @method self execute($callable)
 * @method self expectTo($prediction)
 * @method self expect($prediction)
 * @method self amGoingTo($argumentation)
 * @method self am($role)
 * @method self lookForwardTo($achieveValue)
 * @method self comment($description)
 * @method \Codeception\Lib\Friend haveFriend($name, $actorClass = NULL)
 *
 * @SuppressWarnings(PHPMD)
*/
class UnitTester extends \Codeception\Actor
{
    use _generated\UnitTesterActions;

    private ?VerifyMocksDummy $mock = null;

    #[Given('a mock expecting one call')]
    public function aMockExpectingOneCall(): void
    {
        $this->mock = Stub::make(VerifyMocksDummy::class, ['call' => Expected::once('mocked')]);
    }

    #[Given('a stub without expectations')]
    public function aStubWithoutExpectations(): void
    {
        $this->mock = Stub::make(VerifyMocksDummy::class, ['call' => 'stubbed']);
    }

    #[When('the mock is called')]
    public function theMockIsCalled(): void
    {
        $this->mock->call();
    }

    #[When('an exception is thrown')]
    public function anExceptionIsThrown(): void
    {
        throw new RuntimeException('original gherkin error');
    }
}

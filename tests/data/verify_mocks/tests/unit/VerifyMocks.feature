Feature: verify mocks

  Scenario: gherkin unmet
    Given a mock expecting one call

  Scenario: gherkin met
    Given a mock expecting one call
    When the mock is called

  Scenario: gherkin pure stub
    Given a stub without expectations

  Scenario: gherkin throws
    Given a mock expecting one call
    When an exception is thrown

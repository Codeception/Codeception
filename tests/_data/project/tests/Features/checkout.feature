Feature: checkout
  In order to buy products
  As a customer
  I want to be able to buy several products

  Background:
    Given I have product with $100 price in my cart

  Scenario: several products
    Given I have product with $600 price in my cart
    When I go to the "checkout"
    Then my order amount is "700"

  @tables
  Scenario: products of a table
    Given I have products in my cart
      | name | price |
      | Book | 5     |
      | Lamp | 45    |
    Then my order amount is $150

  Scenario Outline: discounts
    When my discount is <percent> percent
    Then my order amount is <total>

    Examples:
      | percent | total |
      | 10      | 90    |

  @shortcut
  Scenario: redefined steps
    Then my order amount is 0

  Scenario: undefined steps
    When I pay with a cheque

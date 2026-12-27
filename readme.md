[![Stand With Ukraine](https://raw.githubusercontent.com/vshymanskyy/StandWithUkraine/main/banner-direct.svg)](https://stand-with-ukraine.pp.ua)

# Codeception

[![Latest Stable Version](https://poser.pugx.org/codeception/codeception/v)](https://packagist.org/packages/codeception/codeception)
[![Total Downloads](https://poser.pugx.org/codeception/codeception/downloads)](https://packagist.org/packages/codeception/codeception)
[![Monthly Downloads](https://poser.pugx.org/codeception/codeception/d/monthly)](https://packagist.org/packages/codeception/codeception)
[![Daily Downloads](https://poser.pugx.org/codeception/codeception/d/daily)](https://packagist.org/packages/codeception/codeception)
[![StandWithUkraine](https://raw.githubusercontent.com/vshymanskyy/StandWithUkraine/main/badges/StandWithUkraine.svg)](https://github.com/vshymanskyy/StandWithUkraine/blob/main/docs/README.md)
[![Build status](https://github.com/Codeception/Codeception/workflows/build/badge.svg)](https://github.com/Codeception/Codeception/actions?query=workflow%3Abuild)

**Modern PHP Testing for everyone**

Codeception is a modern full-stack testing framework for PHP.
Inspired by BDD, it provides an absolutely new way of writing acceptance, functional and even unit tests.

#### Contributions

At Codeception we are glad to receive contributions from the community. If you want to send additions or fixes to the code or the documentation please check the [Contributing guide](https://github.com/Codeception/Codeception/blob/main/CONTRIBUTING.md).

### At a Glance

Describe what you test and how you test it. Use PHP to write descriptions faster.

Run tests and see what actions were taken and what results were seen.

#### Sample test

``` php
$I->amOnPage('/');
$I->click('Pages');
$I->click('New');
$I->see('New Page');
$I->submitForm('form#new_page', ['title' => 'Movie Review']);
$I->see('page created'); // notice generated
$I->see('Movie Review','h1'); // head of page is our title
$I->seeInCurrentUrl('pages/movie-review'); // slug is generated
$I->seeInDatabase('pages', ['title' => 'Movie Review']); // data is stored in database
```

For unit testing you can stay on classic PHPUnit tests, as Codeception can run them too.

## Installation

### Composer

```bash
composer require "codeception/codeception" --dev
```

Codeception 6 requires PHP 8.4 and PHPUnit 12.5 or 13.4 and later. Modules whose releases only accept Codeception 5 work as well, given an alias:

```bash
composer require --dev "codeception/codeception:6.0.0-RC2 as 5.4.0" codeception/module-redis
```

The alias stays at this version, so raise it with each release. The modules asserts, cli, db, doctrine, filesystem, laravel, phpbrowser, rest, symfony and webdriver don't need one.

Projects with `.feature` files also need:

```bash
composer require --dev behat/gherkin
```

PHPUnit is part of the installation. Projects that have no unit tests and don't use its assertions, which most modules do, can leave it out in their `composer.json`:

```json
"replace": {"phpunit/phpunit": "*"}
```

Packages that extend the core itself need a release for version 6, among them wp-browser, Magento's MFTF and Spryker's Testify.

See the [changelog](CHANGELOG-6.x.md) when upgrading.

### Phar

Download `codecept.phar` from the [latest release](https://github.com/Codeception/Codeception/releases/latest).
Phars of older versions are attached to their [releases](https://github.com/Codeception/Codeception/releases).
The phar requires PHP 8.4 or newer.

Copy it into your project.

You can also make Codeception an executable and put it into your `$PATH`, for instance:

```
wget https://github.com/Codeception/Codeception/releases/latest/download/codecept.phar

chmod +x codecept.phar

sudo mv codecept.phar /usr/local/bin/codecept
```

You can then run Codecept in the command line using: `codecept bootstrap`, `codecept run`, etc

Run CLI utility:

```
php codecept.phar
```

Update it to the latest release of the same major version with `php codecept.phar self-update`.

See also [Installation](https://codeception.com/install) | **[QuickStart](https://codeception.com/quickstart)**

## Getting Started

After you successfully installed Codeception, run this command, or `vendor/bin/codecept bootstrap` if you installed it with Composer:

```
codecept bootstrap
```

This will create a default directory structure and default test suites.

## Documentation

[View Documentation](https://codeception.com/docs/Introduction)

The documentation source files can be found at https://github.com/Codeception/codeception.github.com/tree/master/docs/.

## License
[MIT](https://github.com/Codeception/Codeception/blob/main/LICENSE)

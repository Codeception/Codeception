# How to contribute

At Codeception we are glad to receive contributions and patches from the community. A few guidelines keep things manageable:

1. [Fork](https://docs.github.com/en/pull-requests/collaborating-with-pull-requests/working-with-forks/fork-a-repo) the repository and create a branch based on `main` for each fix or feature.
2. Make your changes, along with tests for them.
3. Open a pull request against `main`. Each one should contain a single change.

Bigger changes should have an issue first, so they can be discussed before you spend time on them. If there already is one, leave a comment that you are working on it. Small changes and fixes of the documentation don't need an issue.

Bug reports with a failing test, or a repository that shows the failure, are the fastest to be fixed.

## Code

* `src/Codeception` is what projects, modules and extensions rely on: classes, methods and settings that are there have to stay.
* `src/Codeception/Internal` is not covered by that and may change at any time.
* `ext` are the extensions that come with the framework.

The code follows [PSR-12](https://www.php-fig.org/psr/psr-12/). `composer cs` and `composer stan` check it, given that `phpcs`, `php-cs-fixer` and `phpstan` are installed. Findings of PHPStan are fixed in the code: no annotations for it and no ignored errors.

## Tests

Released modules only accept Codeception 5, so Composer has to be told that this is compatible:

```bash
COMPOSER_ROOT_VERSION=5.4.x-dev composer install
```

`composer test` runs them all:

* `tests/Unit` are test cases of PHPUnit, for classes on their own. PHPUnit itself runs them, so that they tell what is wrong even if the framework doesn't start.
* `tests/Cli` run `codecept` in a copy of the project in `tests/_data/project`, and look at what a person would see. Most features belong here.

`php tools/coverage.php composer test` measures what all processes of this or another command execute. It needs the extension pcov.

### Modules and extensions

`tools/ecosystem.php` takes clones of the repositories of [github.com/Codeception](https://github.com/Codeception) from `../codeception`, installs them with this version of the framework and runs their own tests:

```bash
docker compose -f tools/services.yml up -d --wait
php tools/ecosystem.php install
php tools/ecosystem.php run
```

Both commands accept names of targets, and `JOBS` sets how many run at once. `php tools/ecosystem.php list` shows all targets, and the repositories that are left out with the reason for each.

* `retrocompatibility` runs the tests of Codeception 5. It needs Xdebug installed, but not enabled.
* `untested-modules` checks the modules that have no tests of their own.
* `codeception.github.com` compares the generated reference with the published one.

The harness needs `rsync`, and PHP the extensions that the modules use: apcu, curl, intl, mbstring, memcached, mongodb, pdo_mysql, pdo_pgsql, pdo_sqlite, pdo_dblib, pdo_sqlsrv, soap, phalcon, imagick, and pcov for coverage. `mongosh`, the MongoDB database tools, Node.js and a browser installed by Playwright are required as well.

## Documentation

The guides are in the repository of the website: [codeception.github.com](https://github.com/Codeception/codeception.github.com/tree/master/docs). The reference of commands, extensions, `Module`, `InitTemplate` and other classes is generated from the comments in this repository, so mind how they read there.

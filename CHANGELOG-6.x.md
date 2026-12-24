#### 6.0.0

The core has been rewritten from scratch. Projects, modules and extensions of Codeception 5 work as they are, except for:

**Requirements:**

* PHP 8.4 or later
* PHPUnit 12.5 or 13
* Symfony components 5.4, 6.4, 7.4 or 8
* Modules whose releases only accept Codeception 5 need an alias in `composer.json` of the project: `"codeception/codeception": "6.0.0 as 5.4.0"`. Raise the version with each release

**Behaviour changes: choosing and running tests**

* `codecept run Unit,Typo` fails when one of the suites doesn't exist, instead of running the others
* A class named `*Test` that has tests, but doesn't extend a test case, stops the run with an explanation
* Attributes of PHPUnit, such as `#[DataProvider]`, `#[Group]`, `#[TestWith]`, `#[DependsOnClass]` and `#[BackupGlobals]`, and the annotation `@test` work with PHPUnit 13 as well, so more tests may run. Those for its runner don't, such as `#[RunInSeparateProcess]`, `#[Repeat]` and `#[Retry]`
* A unit test whose data provider returns nothing is an error, as in PHPUnit. Data providers can be overridden in subclasses, and an exception in one tells which it was
* Public static methods of a Cest are no tests, so that they can be data providers
* A test case that depends on a test which doesn't exist is an error instead of skipped, and all data sets of a test have to pass for the ones that depend on it
* Tests stay in the same shard as the tests of their suite they depend on, and shuffled tests have another order for a given seed: update all machines of a build at once
* `setUpBeforeClass()` and `tearDownAfterClass()` run around their class instead of around the suite. Methods with `#[BeforeClass]` and `#[AfterClass]` have to be static
* Suites without tests don't call `_beforeSuite` and `_afterSuite`
* Failures of `_failed` and `_after` of a Cest are reported in addition to the one of the test
* A module that skips a test in `_before` no longer causes an error, and an exception in `_after` of a module is an error of that test instead of the end of the run
* An interrupted run fails, even if the test caught the exception. Fatal errors exit with 125
* Snapshots are decoded to arrays instead of objects, and `--debug` doesn't update them when nobody can confirm it, such as in CI
* `:num` in steps of Gherkin keeps the minus sign. A step that several contexts define is taken from the ones of tags first, then of roles
* `@group a b` adds a test to two groups

**Behaviour changes: configuration, reports and commands**

* `extends` of a suite wins over the settings in `codeception.yml`
* Patterns of `include` don't expand `{a,b}`, and have to find a project
* A params file in PHP is read once per run
* `settings: backup_globals: true` has an effect, and it's off by default
* Group files that a pattern finds are named by the part that `*` stands for: `x_*: groups/part_*.txt` makes `x_a.txt` out of `part_a.txt`
* Coverage needs `include`, leaves out `src/A.php` for the pattern `src/*/*.php`, doesn't expand `{a,b}`, covers hidden files, and `#[CoversClass]` has to name a class that exists
* Remote code coverage (`remote: true`) needs PHPUnit 12.5 until c3 supports php-code-coverage 14
* JUnit reports leave out suites without tests
* `codecept run packages/a/tests` uses the extensions and the output directory of the project it's started in
* `codecept clean` also empties `_generated`
* `generate:scenarios` shows expressions as they are written, and each scenario of a feature on its own instead of the whole file for each of them
* The extension RunProcess tells when a process has terminated with an error
* The width of the output is fixed
* `codecept dry-run` stops at an action that returns an intersection type with a class
* `_completion --use-vendor-bin` has no effect

**Behaviour changes: modules and extensions**

* `_inject()` is called on modules without `DependsOnModule` as well
* Helpers are looked up by their namespace, not by the last part of it
* `Codeception\Subscriber\Console` can't be extended by reporters. Extend `Codeception\Extension` and implement `ConsolePrinter`, like `DotReporter`
* A helper can't be enabled next to a module of the same name, such as `\Db` and `Db`
* Helpers are named without a leading backslash, e.g. by `getModules()`
* `_reconfigure()` of extensions isn't called at the start
* Listeners get a step of a feature itself, instead of an empty comment whose `getMetaStep()` returns it
* The extensions in `Codeception\Extension` have other methods and parameters, which concerns their subclasses
* `Metadata::getParam()` returns a list for each name, in lower case
* `Configuration::suites()` returns a list, and `Suite::getBaseName()` doesn't contain the namespace

**Removed:**

* Running tests with `new Codeception\Codecept($options)`, only its constant `VERSION` is left
* The subscribers in `Codeception\Subscriber` and generators in `Codeception\Lib\Generator` that were internal to the core. Packages that extend them, such as Magento's MFTF and Spryker's Testify, need a release for version 6
* `getResultAggregator()` of tests: listen to the events of tests, or call `SuiteEvent::getResult()` after the suite
* `addTest()`, `addSuccessful()`, `addWarning()`, `addToAssertionCount()`, `warningCount()`, `getLastFailure()`, `popLastFailure()` and `wasSuccessfulAndNoTestIsRiskyOrSkippedOrIncomplete()` of `ResultAggregator`
* The internal event `suite.start`
* `Scenario::getMetaStep()` and `Scenario::setMetaStep()`, `Configuration::baseDir()`, `Configuration::loadBootstrap()`, `Suite::run()`, `Suite::addTest()`, `fetchDependencies()` of tests, except for `TestCaseWrapper`, `Step::saveTrace()`, `Codecept::versionString()`, `Metadata::setParamsFromAnnotations()` and `Metadata::setParamsFromAttributes()`
* The option `animate_slides` of the extension Recorder and the template `init Dependencies`
* The settings `be_strict_about_changes_to_global_state`, `disallow_test_output` and `lint`, which had no effect
* Classes and methods that only the core used, such as the traits `Codeception\Test\Feature\AssertionCounter` and `CodeCoverage`, the interfaces `Codeception\Test\Interfaces\Dependent`, `Plain` and `StrictCoverage`, `Codeception\Test\Filter`, `Codeception\Reporter\JUnitReporter`, `Codeception\Step\Skip`, `Codeception\Lib\Console\MessageFactory`, `Codeception\Util\StackTraceFilter` and `Codeception\Coverage\SuiteSubscriber`
* The property `isTry` of steps, which custom step decorators used to set
* The requirements `symfony/finder` and `symfony/css-selector`: add them to the project if it uses them

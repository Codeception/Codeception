#### 6.0.0

The core has been rewritten from scratch. Projects, modules and extensions of Codeception 5 work as they are, except for:

**Requirements:**

* PHP 8.4 or later
* PHPUnit 12.5 or 13.5 and later
* Symfony components 7.4 or 8.1 and later. The module for Lumen doesn't support them
* Modules whose releases only accept Codeception 5 need an alias in `composer.json` of the project: `"codeception/codeception": "6.0.0 as 5.4.0"`. Raise the version with each release
* Packages that extend the core itself need a release for version 6, among them wp-browser, Magento's MFTF and Spryker's Testify

**Behaviour changes: choosing and running tests**

* `codecept run Unit,Typo` fails when one of the suites doesn't exist, instead of running the others
* A class named `*Test` that has tests, but doesn't extend a test case, stops the run with an explanation
* Attributes of PHPUnit, such as `#[DataProvider]`, `#[Group]`, `#[TestWith]`, `#[DependsOnClass]` and `#[BackupGlobals]`, and the annotation `@test` work with PHPUnit 13 as well, so more tests may run. Those for its runner don't, such as `#[RunInSeparateProcess]`, `#[Repeat]`, `#[Retry]`, `#[IgnoreDeprecations]` and `#[WithoutErrorHandler]`
* A unit test that takes arguments is an error if its data provider returns nothing. Data providers can be overridden in subclasses, and an exception in one tells which it was
* Public static methods of a Cest are no tests, so that they can be data providers
* A test case that depends on a test which doesn't exist is an error instead of skipped, and all data sets of a test have to pass for the ones that depend on it
* Tests stay in the same shard as the tests of their suite they depend on, and shuffled tests have another order for a given seed: update all machines of a build at once
* `setUpBeforeClass()` and `tearDownAfterClass()` run around their class instead of around the suite. Methods with `#[BeforeClass]` and `#[AfterClass]` have to be static
* Suites without tests don't call `_beforeSuite` and `_afterSuite`, nor send `suite.before` and `suite.after`. If `_beforeSuite` of a module fails, `_afterSuite` is called nonetheless
* Failures of `_failed` and `_after` of a Cest are reported in addition to the one of the test
* A module that skips a test in `_before` no longer causes an error, and an exception in `_after` of a module is an error of that test instead of the end of the run
* An interrupted run fails, even if the test caught the exception. Fatal errors exit with 125
* Snapshots are decoded to arrays instead of objects, and `--debug` doesn't update them when nobody can confirm it, such as in CI
* Features are read the way Cucumber and Behat 4 do it: `Rule:` works, and a step may have both a text and a table. Lines below the title of a scenario are its description instead of a part of its name, `\n` in a cell of a table is a line break, and unknown languages and spaces in tags are errors. `getTags()` of a node from the parser keeps the `@`
* `:num` in steps of Gherkin keeps the minus sign. A step that several contexts define is taken from the ones of tags first, then of roles
* Steps of Gherkin accept more than two alternatives, such as `click/tap/press`, and endings of two letters in brackets, such as `tax(es)`
* Tags of `Examples` tables add their scenarios to groups and choose contexts, and the `path` of contexts includes classes at any depth
* `@group a b` adds a test to two groups, and `-g a,b`, `-x a,b` and `--skip a,b` are lists
* An exception at the top level of a test file ends the run
* `run` creates the class of an actor that is missing

**Behaviour changes: configuration, reports and commands**

* The file that a suite extends wins over `codeception.yml` and the `.dist.yml` file of the suite. The one that `codeception.yml` extends wins over `codeception.dist.yml` and the default settings
* A suite that is configured in `codeception.yml` as well as in its own file uses both, and its own file wins
* Of the options of `run`, only `colors` and `silent` can be set below `settings` in `codeception.yml`, but not `fail-fast`, `groups`, `shard`, `steps` and others
* `--override` applies to included projects, too
* Placeholders of params are replaced in values, not in the text of the file: `[%list%]` is one entry, and `80%n%` is a text
* Patterns of `include` don't expand `{a,b}`, and have to find a project
* A params file in PHP is read once per run
* `settings: backup_globals: true` has an effect, and it's off by default
* `x_*: groups/part_*.txt` calls the group of `part_a.txt` `x_a.txt` instead of `x_part_a.txt`
* Coverage needs `include`, leaves out `src/A.php` for the pattern `src/*/*.php`, knows no wildcard except for `*`, and covers hidden files. `#[CoversClass]` with a class that doesn't exist causes a warning, and `strict_covers_annotation` has an effect
* Data of c3 is removed before each suite, so parallel runs need a server each
* Remote code coverage (`remote: true`) needs PHPUnit 12.5 until c3 supports php-code-coverage 14
* JUnit reports leave out suites without tests, and contain each failure of a test with conditional assertions
* Full names of tests contain the data set, such as `ACest.php:test#0` or `ATest.php:test@name`: in the output, in `_output/failed` and from `Descriptor::getTestFullName()`
* Underscores in names of tests are printed as spaces
* `✔` and `✖` are printed on Windows as well, unless `--no-ansi` is given
* Failed assertions of unit tests are counted, too
* `config:validate` and `gherkin:steps` print another format, and `run` no longer prints the groups. A missing configuration exits with 1
* `bootstrap` and `init` install modules only if they can ask, and suites of `bootstrap` have conditional assertions
* `codecept run packages/a/tests` uses the extensions and the output directory of the project it's started in
* `codecept clean` also empties `_generated`
* `generate:scenarios` shows expressions as they are written, and each scenario of a feature on its own instead of the whole file for each of them
* The extension RunProcess tells when a process has terminated with an error
* The width of the output is fixed
* `codecept dry-run` stops at an action that returns an intersection type, unless `Codeception\Util\Maybe` implements all of it, such as `Countable&Traversable`. It leaves out the code of `$I->execute()`
* `_completion --use-vendor-bin` has no effect

**Behaviour changes: modules and extensions**

* `_inject()` is called on modules without `DependsOnModule` as well
* Helpers are looked up by their namespace, not by the last part of it
* `Codeception\Subscriber\Console` can't be extended by reporters. Extend `Codeception\Extension` and implement `ConsolePrinter`, like `DotReporter`
* A helper can't be enabled next to a module of the same name, such as `\Db` and `Db`
* Helpers are named without a leading backslash, e.g. by `getModules()`
* `_reconfigure()` of extensions isn't called at the start
* `$I->execute()` is a step with events, and steps of `dontSee*` and `assert*` are a `Step\Assertion`
* Listeners and `_failed` get the original exception of a conditional assertion instead of `ConditionalAssertionFailed`
* Listeners of `result.print.after` are called after the summary
* Listeners get a step of a feature itself, instead of an empty comment whose `getMetaStep()` returns it
* The extensions in `Codeception\Extension` have other methods and parameters, which concerns their subclasses
* `Metadata::getParam()` returns a list for each name, in lower case
* `Configuration::suites()` returns a list, and `Suite::getBaseName()` doesn't contain the namespace

**Removed:**

* Running tests with `new Codeception\Codecept($options)`, only its constant `VERSION` is left
* The subscribers in `Codeception\Subscriber` and generators in `Codeception\Lib\Generator` that were internal to the core
* `getResultAggregator()` of tests: listen to the events of tests, or call `SuiteEvent::getResult()` after the suite
* `addTest()`, `addSuccessful()`, `addWarning()`, `addToAssertionCount()`, `getLastFailure()`, `popLastFailure()` and `wasSuccessfulAndNoTestIsRiskyOrSkippedOrIncomplete()` of `ResultAggregator`
* The internal event `suite.start`
* `Scenario::getMetaStep()` and `Scenario::setMetaStep()`, `Configuration::baseDir()`, `Configuration::loadBootstrap()`, `Suite::run()`, `Suite::addTest()`, `fetchDependencies()` of tests, except for `TestCaseWrapper`, `Step::saveTrace()`, `Codecept::versionString()`, `Metadata::setParamsFromAnnotations()` and `Metadata::setParamsFromAttributes()`
* The option `animate_slides` of the extension Recorder and the template `init Dependencies`
* The settings `be_strict_about_changes_to_global_state`, `disallow_test_output` and `lint`, which had no effect
* Methods and properties that were hardly of use outside of the core: `Module::$storage`, `Extension::$globalConfig`, `Step::$executed`, `Meta::setPrefix()`, `Meta::setTraceInfo()`, `Configuration::applyOverrides()`, `Annotation::raw()`, `Annotation::attribute()`, `Descriptor::getTestDataSetIndex()`, and some of `Output`, `Message` and `HtmlReporter`
* Classes that only the core used, such as the traits in `Codeception\Test\Feature`, the interfaces `Codeception\Test\Interfaces\Dependent`, `Plain` and `StrictCoverage`, `Codeception\Test\Filter`, `Codeception\Reporter\JUnitReporter` and `PhpUnitReporter`, `Codeception\Step\Skip` and `Incomplete`, `Codeception\Exception\RemoteException`, `Codeception\Lib\PauseShell`, `Codeception\Lib\Console\MessageFactory`, `Codeception\Util\StackTraceFilter` and `Codeception\Coverage\SuiteSubscriber`
* The property `isTry` of steps, which custom step decorators used to set
* The requirements `symfony/finder` and `symfony/css-selector`: add them to the project if it uses them

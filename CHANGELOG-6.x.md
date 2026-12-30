#### Unreleased

**Less memory:**

* Passed tests also free the objects with a text of their own that they gave to steps, such as Doctrine entities with `__toString()`, and with them the entity manager. Codeception doesn't ask them for their text, as this runs code of the project once the test is over ([#6956](https://github.com/Codeception/Codeception/pull/6956), [Codeception/module-doctrine#15](https://github.com/Codeception/module-doctrine/issues/15))
* Passed tests free the constraints that they gave to steps, such as `equalTo($entity)`, together with the objects in them

**Behaviour changes:**

* Listeners of `suite.after` and later events get the name of the class instead of the text of such objects and constraints from steps of passed tests. The output of steps and all reports show the text as before. Extensions that need it can read it at `test.end`

**Fixed:**

* Generated actors no longer declare the inherited `execute()`, `expectTo()`, `expect()`, `amGoingTo()`, `am()`, `lookForwardTo()` and `comment()` as `void`, and these methods are documented to return `static`, so that static analysers and IDEs understand chained calls ([#6797](https://github.com/Codeception/Codeception/issues/6797))

#### 6.0.0-RC3

**Independent of PHPUnit:**

* PHPUnit is installed with Codeception as before, and its test cases, attributes, assertions and mocks work as before. Projects that use none of them may leave it out with `"replace": {"phpunit/phpunit": "*"}` in their `composer.json`. Cests, Cepts and features run without it, and so do reports and code coverage
* Unit tests need PHPUnit, and so do the assertions of modules, such as those of Asserts, PhpBrowser, REST and WebDriver. Codeception tells so when they miss it
* `Codeception\TestInterface` and `Codeception\Test\Interfaces\Descriptive` don't extend interfaces of PHPUnit any more, but `Codeception\Test\Test` still implements them, so that modules and extensions find what they expect
* New exceptions for modules and helpers that shouldn't depend on PHPUnit: `Codeception\Exception\Failure`, `Skipped` and `Incomplete`. If PHPUnit is installed, it recognizes them as its own
* The core uses 11 instead of 21 classes that PHPUnit marks as internal, and almost all of them in one place, so that a new version of PHPUnit is less likely to break it

**For formats and frameworks:**

* A test format that implements `Codeception\Test\Loader\ClaimsFiles` is asked for each file before the built-in ones, so that it can share names of files such as `*Test.php` with them. Other formats still come after the built-in ones
* A format whose tests extend `TestCaseWrapper` can run them again with a new test case, given to `renew()`, and tells with `isNextTo()` which names are those of other tests, so that `-g failed` doesn't run tests whose names only start the same
* PHPUnit 13.4.7 is accepted again, so that frameworks and tools which are bound to a version of PHPUnit can be installed next to Codeception

**Behaviour changes:**

* Tests that depend on each other in a circle are errors ([#5318](https://github.com/Codeception/Codeception/issues/5318))
* `ACest.php:show` in a group file and in `_output/failed` no longer selects `showAll` as well, if there is a test called `show`. Other beginnings of names work as before ([#6724](https://github.com/Codeception/Codeception/issues/6724))
* `behat/gherkin` is no longer installed with Codeception. Projects with `.feature` files need `composer require --dev behat/gherkin` ([#6971](https://github.com/Codeception/Codeception/issues/6971))
* `params: [.env, env]` prefers the variables of the environment with vlucas/phpdotenv as well, as it does with symfony/dotenv. For the values of the file, use `[env, .env]` ([#6923](https://github.com/Codeception/Codeception/issues/6923))
* `expectUserDeprecationMessage()` only counts deprecations after `setUp()` and `_before()`, as in PHPUnit
* Missing keys of examples and snapshots that differ throw `Codeception\Exception\Failure` instead of the exception of PHPUnit that it extends, which JUnit reports show as their `type`
* A Codeception that is started inside of a run of PHPUnit doesn't replace the configuration of this run
* `settings: memory_limit` has no value by default. Codeception still raises lower limits of PHP to 1024M, but it leaves higher ones alone, such as those of `php -d memory_limit=-1` or a bootstrap file
* The configuration of PHPUnit is built at the start again, and PHPUnit describes each of its tests for the events that nothing receives. This only uses what PHPUnit offers to everyone, but takes a few milliseconds of what RC2 had saved

**Fixed:**

* Processes that a test forks keep their exit code. They ended with 125 and "COMMAND DID NOT FINISH PROPERLY", so the test believed that they had failed
* Subscribers of the event `Test\Finished` of PHPUnit are notified, so that function mocks of `php-mock/php-mock-phpunit` end with their test
* `#[IgnoreDeprecations]` of PHPUnit works in test cases: these deprecations are neither reported nor thrown by `convert_deprecations_to_exceptions`
* `#[WithoutErrorHandler]` of PHPUnit works in test cases: warnings and notices don't become exceptions in these tests
* Static methods of test cases are tests again, as in Codeception 5 and PHPUnit. RC1 and RC2 left them out without a word

#### 6.0.0-RC2

**Faster and with less memory**, without a setting for it:

* Unit tests, Cests, Cepts and features need about a third less time around the code of the tests than in RC1, and so does printing steps
* Test cases of PHPUnit are created when they are run instead of when they are loaded, so they hold less memory, data sets less than half
* PHPUnit doesn't write out the title and data of each test for events that nothing receives
* Classes that a run doesn't need are not loaded, and events are only created if there are listeners
* The configuration of PHPUnit is built when something reads it, so runs without test cases of PHPUnit start faster
* Steps in page objects and step objects need about a fifth less time, as their calls are found without the whole backtrace
* Steps of Gherkin are only compared with definitions that start with the same words

**Behaviour changes:**

* A listener that adds a copy of a test case to a suite gets a test with a state of its own, instead of one that shares the test case and the injector
* Test cases that aren't run, such as those of other groups, are never created, so their destructors don't run either

**Fixed:**

* Modules that set `$requiredFields` after the constructor of `Module` has run can be enabled without settings, as in Codeception 5
* `getPhpCode()` of steps respects the given length for the whole code instead of only for the arguments, as in Codeception 5
* `getLength()` and `width()` of a console message without an output don't count the tags of styles, as in Codeception 5

#### 6.0.0-RC1

The core has been rewritten from scratch. Projects, modules and extensions of Codeception 5 work as they are, except for:

**How to upgrade:**

1. Stay on Codeception 5.4 and update everything else first: PHP 8.4, PHPUnit 12.5 and Symfony 7.4. Version 5.4 supports all of them, so what fails now has nothing to do with version 6. Most changes in tests come from PHPUnit: version 12 has no `withConsecutive()`, `getMockForAbstractClass()` and `setMethods()` any more, and ignores annotations such as `@before`, `@after` and `@requires` without a word. Use the attributes instead
2. Then require Codeception 6, and `behat/gherkin` if the project has `.feature` files. The first run builds the classes of the actors again
3. Look through this list if you have extensions or reporters of your own, code coverage, shards, test cases that extend `PHPUnit\Framework\TestCase` with `#[BeforeClass]`, or scripts that read `_output/failed` or names of tests
4. If a base class prepares something in `setUp()` that `_before()` of its subclasses needs, rename this method to `_setUp()` and call `parent::_setUp()` in it. `_before()` runs before `setUp()` now, and nothing tells that the order has changed. `_setUp()` keeps the order of version 5, and works with both versions
5. If a helper, an extension or a base class of tests could not be found, its namespace doesn't match its directory. Add the namespace to `autoload-dev` in `composer.json`, such as `"psr-4": {"tests\\codeception\\": "tests/codeception/"}`, and run `composer dump-autoload`

**Requirements:**

* PHP 8.4 or later
* PHPUnit 12.5 or 13.4.7 and later
* Symfony components 7.4 or 8.1 and later. The module for Lumen doesn't support them
* Modules whose releases only accept Codeception 5 need an alias in `composer.json` of the project: `"codeception/codeception": "6.0.0-RC1 as 5.4.0"`. Raise the version with each release
* Packages that extend the core itself need a release for version 6, among them wp-browser, Magento's MFTF and Spryker's Testify

**Behaviour changes: choosing and running tests**

* `codecept run Unit,Typo` fails when one of the suites doesn't exist, instead of running the others
* A class named `*Test` that has tests, but doesn't extend a test case, stops the run with an explanation
* Attributes of PHPUnit, such as `#[DataProvider]`, `#[Group]`, `#[TestWith]`, `#[DependsOnClass]` and `#[BackupGlobals]`, and the annotation `@test` work with PHPUnit 13 as well, so more tests may run. Those for its runner don't, such as `#[RunInSeparateProcess]`, `#[Repeat]` and `#[Retry]`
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
* `--override` applies to included projects, too
* Placeholders of params are replaced in values, not in the text of the file: `[%list%]` is one entry, and `80%n%` is a text
* Patterns of `include` don't expand `{a,b}`, and have to find a project
* A params file in PHP is read once per run
* `settings: backup_globals: true` has an effect, and it's off by default
* `x_*: groups/part_*.txt` calls the group of `part_a.txt` `x_a.txt` as well as `x_part_a.txt`
* Without `coverage: include:`, everything except for `vendor` and the tests is covered, and `exclude` has an effect in this case as well. Patterns that match no file cause a warning and empty reports instead of covering everything that is loaded
* Coverage leaves out `src/A.php` for the pattern `src/*/*.php`, knows no wildcard except for `*`, and covers hidden files. `#[CoversClass]` with a class that doesn't exist causes a warning, and `strict_covers_annotation` has an effect, except for medium and large tests
* The static analysis of covered files is cached in the directory for temporary files
* Data of c3 is removed before each suite, so parallel runs need a server each
* Remote code coverage (`remote: true`) needs PHPUnit 12.5 until c3 supports php-code-coverage 14
* Test cases in JUnit reports have the attribute `classname`, like those of PHPUnit. Jenkins and GitLab identify tests by it, so their history starts anew once
* The HTML report shows all reports that modules attach to a test, as links to files or as text, not only `html` and `png`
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
* The extension RunProcess tells when a process has terminated with an error. Its processes and those of RunBefore don't get the variable `SYMFONY_DOTENV_VARS`, so that Symfony applications respect the values of `params`
* The width of the output is fixed
* `codecept dry-run` stops at an action that returns an intersection type with a final or readonly class. It leaves out the code of `$I->execute()`
* `_completion --use-vendor-bin` has no effect

**Behaviour changes: modules and extensions**

* `_inject()` is called on modules without `DependsOnModule` as well
* `_inject()` and `_before()` of `Codeception\Test\Unit` run before `setUp()`, no matter where it calls `parent::setUp()`
* Once a test has passed and has been reported, its objects are freed. Listeners of `suite.after` still get all tests, but a new instance of a test case, and names of classes instead of objects from `getArguments()` of steps. Destructors run after each test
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
* `Suite::getBaseName()` doesn't contain the namespace
* `_initialize()` of an extension in `codeception.yml` is called once instead of once more for each suite
* `Step::getName()` returns the name of the class, such as `Action`, instead of `Step`
* `Example` is an `ArrayObject`, so `json_encode()` returns its data. `Codeception\Util\Maybe` is an `IteratorAggregate`, without `current()` and `next()`
* `Codeception\Codecept`, `Codeception\Test\Descriptor` and `Codeception\Attribute\Incomplete` are final
* Parameters of many public methods have other names, which concerns named arguments
* Methods that override those of the core have to be compatible with stricter types: `skip()` and `incomplete()` of `Scenario` return `never`, `getScenario()` of `Codeception\Test\Unit` never returns null, `create()` of `ModuleContainer` returns a `Module`, and `retry*` actions have the return type of the action
* A command of a project that is called `run:Unit` is what `codecept run Unit` executes with symfony/console 8.2. `codecept run -- Unit` runs the suite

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
* `Suite::reportUselessTests()`, `collectCodeCoverage()`, `reorderDependencies()` and `initPHPUnitConfiguration()`, `realRun()` and `setEventDispatcher()` of tests, `Cest::executeHook()` and `invoke()`, `Metadata::setBeforeClassMethods()` and similar ones, `Lib\Parser::prepareToRun()`, `ModuleContainer::throwMissingModuleExceptionWithSuggestion()`, protected members of the commands such as `Run::runSuites()`, the constants `STATUS_*` of tests except for `OK`, `FAIL` and `ERROR`, the traits `StaticEventsTrait`, `ActorTrait` and `TemplateHelpersTrait`, and the fourth parameter of `Codeception\Util\Template`
* The property `isTry` of steps, which custom step decorators used to set
* The requirements `symfony/finder` and `symfony/css-selector`: add them to the project if it uses them

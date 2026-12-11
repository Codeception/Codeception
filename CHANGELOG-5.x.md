#### 5.4.0

**Behaviour changes:**

* `--override` values now take precedence over suite and environment config (#6985)
* A single `#[Examples]` attribute with non-array arguments now describes one example instead of one example per argument (#6976)
* Backslashes in step arguments are no longer doubled in output; `Step::clean()` is deprecated (#6983)
* `self-update` downloads from GitHub releases and stays within the current major version; `SelfUpdate::PHAR_URL` was removed (#6970)
* `--version` output now spans multiple lines and lists installed modules (#6981)
* The HTML report lists errored tests in a separate "Errors" tab instead of "Failed" (#6989)
* Cests marked `#[CoversNothing]` no longer contribute to code coverage (#6968)

**Changes:**

* Bump Debian version in Dockerfile (bullseye -> trixie) in #6959
* Update contributor docs and Docker test setup in #6962
* Build codecept.phar with Box and attach it to GitHub releases in #6960
* Fix `#[CoversNothing]` coverage with PHPUnit 12 in #6968
* Build and push the Docker images with GitHub Actions by in #6961
* Fix dead "See Source" links in ext/README.md by @farisbasha in #6969
* Remove leftover debug output of --override values in config:validate in #6964
* Respect coverage settings with php-code-coverage 14 in #6966
* Fix generate:test producing invalid code for suites without an actor in #6967
* Warn in config:validate when no suites are defined in #6965
* Allow PHP constants in YAML configuration files in #6963
* Self-update from GitHub releases in #6970
* Add `#[ExampleRow]` attribute to describe a single example in #6975
* Allow a single `#[Examples]` attribute to describe one example in #6976
* Update Configuration.php: Adding path to missing config file error message by @ThomasLandauer in #6939
* Build Docker images for all supported PHP versions in #6978
* Make the PHP version of the Docker test setup configurable in #6979
* Fix PHP 8.6 deprecation warning in #6974
* Fix typos and outdated information in documentation in #6977
* Remove outdated files in #6988
* Fix TypeError for repeated `#[Depends]` attributes in unit tests in #6980
* Fix "Array to string conversion" for array groups in included apps in #6982
* Fix class detection for readonly anonymous classes in #6987
* List installed modules in --version output in #6981
* Let --override take precedence over suite and environment config in #6985
* Ignore deleted tests in failed group in #6984
* Do not double backslashes in step arguments in #6983
* Publish Docker images for arm64 in #6986
* Show errored tests separately in the HTML report in #6989
* Test each supported PHPUnit major version in CI in #6990

#### 5.3.7

* Fix compatibility with phpunit 13.4 by @W0rma in #6953

#### 5.3.6

* Prevent serialization of non-backed enums by @innerfly in #6796
* Fix cs by @W0rma in #6930
* Fix typo in Debug::debug() docblock by @rhuijts in #6934
* Update Configuration.php: Minor rewording of error message by @ThomasLandauer in #6936
* Improve handling of coverage exclude option on PHPUnit 11+ by @marcovtwout in #6937
* Add support for phpunit/php-code-coverage 14.0 by @michalbundyra in #6938
* catch general Throwable for before test execution code by @applyACS in #6929
* Support for Variadic parameters by @mvvelde in #6932
* Fix compatibility with sebastian/diff v8.3.0 + v9.0.0 by @W0rma in #6941
* Migrate internal tests to the canonical v5 Support layout by @TavoNiievez in #6943
* Fix `ArgumentCountError` in ReportPrinter when test names contain `%` characters by @Fahl-Design in #6927
* Minor: More details about `codecept run -g failed` by @ThomasLandauer in #6926
* Bump actions/checkout and actions/cache by @W0rma in #6948

#### 5.3.5

* PHP 8.5: Avoid accessing deprecated $http_response_header by @W0rma in #6924
* Add support for PHPUnit 13 by @W0rma in #6925

#### 5.3.4

* Use attributes syntax in gherkin:snippets in #6917
* PHP 8.5: Fix usage of deprecated $http_response_header in #6919
* Do not expect the register_argc_argv ini setting in cli for php >= 8.5 in #6921

#### 5.3.3

* Fix empty data provider case by @joester89 in #6866
* Fix Composer `branch-alias` for feature releases 5.3.x by @llaville in #6879
* Add guard before deleting directory by @fabacino in #6877
* Remove Reflection*::setAccessible() usage by @Disservin in #6869
* Update RunProcess.php: Removing MailCatcher by @ThomasLandauer in #6815
* update readme links by @Arhell in #6882
* chore: allow installation of lib-asserts v3 by @W0rma in #6887
* Replace backtick with shell_exec to prevent php8.5 deprecation by @craig-mcmahon in #6892
* Readme updated: Contribution link fixed by @Sunsetboy in #6895
* Update Cest.php: Minor rewording by @ThomasLandauer in #6897
* Update composer.json: Updating description by @ThomasLandauer in #6896
* Fix test for lib-asserts v3 by @W0rma in #6899
* Avoid declaring nullable parameter implicitly in BuildCest by @W0rma in #6900
* Add support for never return type in DryRun by @W0rma in #6901
* Fix ci when using behat/gherkin v4.15 by @W0rma in #6902
* Test against PHP 8.5 by @W0rma in #6903
* CI: fix module-phpbrowser test in experimental build by @W0rma in #6904
* Bump actions/checkout from 3 to 6 by @dependabot[bot] in #6893
* Remove obsolete version check in tests by @W0rma in #6907
* Add support for iterable return type in DryRun by @W0rma in #6906
* Add support for symfony 8 by @W0rma in #6898
* Use upper-cased suite names by @W0rma in #6909
* Update readme.md: Cleaning up Installation by @ThomasLandauer in #6911
* Update Run.php: Adding `codecept run -g failed` by @ThomasLandauer in #6910

#### 5.3.2

* Rollback getSubscribedEvents Extension refactor by @TavoNiievez in #6862

#### 5.3.1

* Issue 6857: Update Actor::__call() to have return type 'mixed' by @troy-rudolph in #6858
* Fix auto-injection of the tester property by @W0rma in #6856

#### 5.3.0

* Update readme.md by @rossaddison in #6834
* Fix loading keywords in behat/gherkin v4.12 by @W0rma in #6839
* Update Scenario.php: Adding default value to current() by @ThomasLandauer in #6798
* Simplify Step classes by @TavoNiievez in #6842
* Simplify reporter classes by @TavoNiievez in #6803
* Simplify Subscriber classes by @TavoNiievez in #6843
* Fix AssertsTest CI pipeline by @W0rma in #6847
* Simplify Test classes by @TavoNiievez in #6845
* Simplify Template classes by @TavoNiievez in #6844
* Simplify Util classes by @TavoNiievez in #6846
* Simplify src root classes by @TavoNiievez in #6849
* Remove PHP 8.1 support by @TavoNiievez in #6848
* Migrate commands to use AsCommand attribute by @TavoNiievez in #6850
* Add PHPStan integration by @TavoNiievez in #6851

#### 5.2.1

* Support PHPUnit 12 by @W0rma in #6826
* Fix missing absolute path resolving in ParamsLoader by @garvinhicking in #6828

#### 5.2.0

* Fix FAIL message color highlighting by @antonvolokha in #6754
* Update the codebase to PHP 8.1 by @TavoNiievez in #6747
* generate:cest: Adding `declare(strict_types=1);` and return type `void` to generated files by @ThomasLandauer in #6736
* Declare nullable parameter types explicitly by @W0rma in #6774 , #6775
* chore: Included githubactions in the dependabot config (#6471) by @SamMousa in #6783
* Added new option --disable-coverage-php to skip coverage.serialized report by @adrenalinkin in #6761
* chore: add branch alias for main to fix composer install with dev deps by @SamMousa in #6787
* chore(ci): prevent test CI running twice on PR branches by @SamMousa in #6788
* Simplify classes by @TavoNiievez in #6767 , #6750 , #6764
* PHP 8.4: `E_STRICT` deprecation by @W0rma in #6802
* Fix PHP 8.4 deprecation. by @kagg-design in #6811
* Fix test suite names in bootstrap command by @W0rma in #6813
* Docs (minor) by @ThomasLandauer in #6804 , #6805 , #6806 , 6807 , #6792 , #6810 , #6751 , #6744

#### 5.1.2

* Prevent unrelated error from being displayed if a scenario step has failed by @craig-mcmahon in #6743
* Replace Laravel5 with Laravel module in module installation suggestion by @W0rma in #6742

#### 5.1.1

* Reimplemented coverage:exclude option for PHPUnit 11 in #6739
* Improved output of Bootstrap command  by @ThomasLandauer in #6735

#### 5.1.0

* Support PHPUnit 11
* Note: PHPUnit 11 does not support excluding files from code coverage report

#### 5.0.13

* Add actor to Cest tests dataProviders by @weeg in #6696
* Support symfony 7 by @W0rma in #6723
* Avoid infinite loop while waiting for all running tests to finish by @MarcelBolten in #6710
* Add missing "Attribute::IS_REPEATABLE" to DataProvider attribute by @Fahl-Design in #6715
* Support binary data in test examples by @pongee in #6708
* Improve rendering of $I->assertThat step by @jtheuerkauf in #6719

#### 5.0.12

* Wait for all tests to finish before accessing the serialized test results by @MarcelBolten in #6702
* Updated Support Ukraine link in version string

#### 5.0.11

* Fix sharding for empty tests file by @SamMousa in #6667
* Add AllowDynamicProperties attribute to Unit by @erickskrauch in #6666
* Include mock expectations in assertion count by @rene-bos in #6672
* Allow multiple test dependencies by @mbrodala in #6676
* JUnitReporter: Fixed compatibility with PHPUnit 10.3 by @Naktibalda in #6685

#### 5.0.10

* JUnitReporter: Fixed compatibility with PHPUnit 10.0.16 #6656
* Recorder extension: Fixed type error #6643 by @thomashohn
* Validate test filter pattern without warning #6641 by @dmitryuk

#### 5.0.9

* JUnitReporter: Do not set 'useless' testsuite attribute in strict mode #6635 by @gileri
* Fixed static $defaultName deprecated in _completion command #6633 by @dmitryuk
* Replaced object property assertions removed from PHPUnit 10

#### 5.0.8

* Support for PHPUnit 10

#### 5.0.7

* Disabled phpcs checks in generated action files #6621
* `$I->wantTo()` no longer changes test title at runtime #6622
* Display correct failed step when failures and errors happened during test run #6623
* Fixed indentation of `step_decorators` in config files generated by `bootstrap` #6624
* Enabled `Conditional`, `Retry` and `tryTo` decorators in acceptance suite generated by `bootstrap` #6624  
* Improved handling of anonymous classes in parser #6626

#### 5.0.6

* Fixed `canSee` assertions in Unit format #6610
* `tryTo` methods must return boolean result #6614
* Fixed various issues with handling of `@skip` and `@incomplete` annotations and attributes in Cest format #6617
* Stopped adding `__mocked` field to mocks created by Stub library #6620
* Fixed deprecated string syntax in Run command #6618 by @shtiher-pp

#### 5.0.5

* Don't disable test shuffling when --shard option is used (#6605)
* Provided typed signatures for attributes (#6600) by @mdoelker
* Support for Attributes in generated Actions files (#6593) by @yesdevnull
* Fixed expectNotToPerformAssertions in unit tests (#6602) by @yesdevnull

#### 5.0.4

* Execute FailFast subscriber before module _failed hooks #6586 by @yesdevnull
* Fixed parsing of @skip annotation #6596
* Undeprecated untyped method arguments in Cest format #6591
* Removed unnecessary overrides of $resultAggregator property in Unit format and TestCaseWrapper #6590
* Print failure/error/warning/skipped/incomplete messages in HTML reports #6595
* Fixed counting of successful tests #6595

#### 5.0.3

* Fixed passing test result to dependent tests in unit tests (#6580)
* Fixed `TypeError` when @coversNothing annotation is used by Slamdunk (#6582)
* `codecept init unit` creates `tests/Support` directory (#6578)
* Fixed phar file url in `self-update` command by @voku (#6563)
* Added message how to exit Codeception console by @ThomasLandauer (#6561)
* Improved compatibility with PHPUnit 10

#### 5.0.2

* Fixed remote code coverage for namespaced suites (#6533)
* Fixed data provider in abstract Cest class @p-golovin (#6560)
* Fixed issue when include groups and test groups empty @geega (#6557)

#### 5.0.1

* Propagate --ext and --override parameters to included test suites by @calvinalkan (#6536)
* Fixed false negative message about stecman/symfony-console-completion package by @geega (#6541)
* Fixed a number of issues in template functionality (#6552)
* Fixed DataProvider, to properly load dataProviders from abstract classes by @Basster (#6549)

#### 5.0.0

Summary of all differences from Codeception 4

##### Added

* Basic attribute support
* `--shard`, `--grep`, `--filter` options
* Test can be filtered by data provider case number or name
* Tests of all formats are reported as useless if they perform no assertions and `reports_useless_tests` setting is enabled
* Array of variables can be passed to all `pause` functions/methods
* Dynamic configuration with parameters can use arrays and other non-string types (#6409)
* `codecept_pause` function and `$this->pause()` in unit tests (#6387)
* Interactive console is executed in the scope of paused test class.
* New code coverage settings:
  - `path_coverage` - enables path and branch coverage
  - `strict_covers_annotation` - marks test as risky if it has `@covers` annotation but executes some other code
  - `ignore_deprecated_code` - doesn't collect code coverage for code having `@deprecated` annotation
  - `disable_code_coverage_ignore` - ignores `@codeCoverageIgnore`, `@codeCoverageIgnoreStart` and `@codeCoverageIgnoreEnd` annotations
* Optional value to `fail-fast` option
* Dynamic configuration with parameters can use arrays and other non-string types

##### Changed

* PHPUnit is no longer the engine of Codeception, but TestCase format is still supported and assertions are still used
* Generators create namespaced test suites by default
* Replaced Hoa Console with PsySH in `codecept console`
* Used Symfony VarDumper in `codecept_debug`
* Fixed DotReporter output format
* Module `after` and `failed` hooks are executed in reverse order
* Introduced strict typing and other features of PHP 7 and 8.
* Cest format can use data providers from other classes
* Fixed injecting dependencies to actor in Cest and Gherkin formats #6506
* Variadic parameters can be skipped in dependency injection #6505
* Deprecated untyped method arguments in Cest format #6521

##### Removed

* `JSON` and `TAP` report formats
* Code coverage blacklist functionality
* `generate:cept` command (`Cept` format itself is deprecated)
* Deprecated class aliases:
  - Codeception\TestCase\Test
  - Codeception\Platform\Group
  - Codeception\Platform\Group
  - Codeception\TestCase
* Settings
  - `log_incomplete_skipped`
  - `paths.log` (replaced by `paths.output`)
  - Suite setting `class_name` (replaced by `actor`)
  - Global setting `actor` (replaced by `actor_prefix`)
* `Configuration::logDir` method (replaced by `Configuration::outputDir` in 2.0)
* Custom reporters implementing TestListener are no longer supported and must be converted to Extensions

##### Supported versions

* PHP 8
* PHPUnit 9 (prepared for upcoming PHPUnit 10)
* Symfony 4.4 - 6.x

#### 5.0.0-RC8

* Deprecated untyped method arguments in Cest format #6521
* Improved code style of generated files #6522
* Removed "Powered by PHPUnit" message #6520

#### 5.0.0-RC7

* Fixed injecting dependencies to actor in Cest and Gherkin formats #6506
* Variadic parameters can be skipped in dependency injection #6505

#### 5.0.0-RC6

* Added new attributes (Prepare, Env, BeforeClass,AfterClass, Given, When, Then)
* Class level attributes are applied to all methods
* Codeception attributes are supported in unit tests
* Cest format can use data providers from other classes

#### 5.0.0-RC5

* Substitute invalid UTF-8 characters in debug and step output by @SamoylenkoSU (#6483)

#### 5.0.0-RC4

* Implemented basic attribute support (#6449) by @DavertMik
* Significantly reduced dependencies on PHPUnit
* Replaced PHPUnit\Framework\TestResult with ResultAggregator
* Added assertionCount method to ResultAggregator 
* DotReporter prints standard result summary (#6441) by @Orchestrator404
* Fixed DotReporter output format
* Fixed fetching remote code coverage data (#6448)
* Loading .env file must not override existing environment variables (#6477)
* All changes from 4.2.0 and 4.2.1:
  * Improved multi-application experience, allow filtering suites by name (#6435) by @calvinalkan
  * Configuration override is passed to included suites (#5978) by @calvinalkan
  * Made dry-run command work with module methods having return types (#6470)
  * Support for expectError/Warning/Notice/Deprecation methods in unit tests (Requires PHPUnit 8.4+)
  * Implemented new setting `convert_deprecations_to_exceptions` (#6469)
  * Action file generator: Do not return when return type is never (#6462)
  * Execute setupBeforeClass/tearDownAfterClass only once (#6481)

#### 5.0.0-RC3

* Fix incorrect type declaration in InitTemplate by @ziadoz
* Stricter check for phpdotenv v5 (older versions are not supported)
* Throw exception if actor setting is missing in suite configuration
* Use correct types in ParamsLoader and Configuration classes, avoid type errors

#### 5.0.0-RC2

* Added `--shard`, `--grep`, `--filter` options (#6399)
* Added new code coverage settings (#6423)
* Dynamic configuration with parameters can use arrays and other non-string types (#6409)
* Introduced `codecept_pause` function and `$this->pause()` in unit tests (#6387)
* Interactive console is executed in the scope of paused test class.
* Array of variables can be passed to all `pause` functions/methods
* Replaced Hoa Console with PsySH in `codecept console`
* Used Symfony VarDumper in `codecept_debug` (#6406)
* Fixed type error in code coverage exclude filter by @W0rma
* Fix type error in Recorder extension

#### 5.0.0-RC1

* Use PHPUnit 9 until PHPUnit 10 is released

#### 5.0.0-alpha3

* Support intersection types in actions
* Introduced PSR-12 code style
* Extracted some code to modules and shared libs
* Fixed new incompatibilities with PHPUnit 10

#### 5.0.0-alpha2

* Generators create namespaced test suites by default (#6071) by @DavertMik
* Test can be filtered by data provider case number or name (#6363) by @Naktibalda
* Removed `generate:cept` command (Cept format is deprecated)
* Removed settings `disallow_test_output` and `log_incomplete_skipped`.
* Removed setting `paths.log` (it was replaced by `paths.output` in Codeception 2.3)
* Removed suite setting `class_name` (replaced by `actor` in Codeception 2.3)
* Removed global setting `actor` (replaced by `actor_prefix` in Codeception 2.3)
* Removed `Configuration::logDir` method (replaced by `Configuration::outputDir` in 2.0)
* ParamLoader throws exception if xml file is used but simplexml extension is missing (#6346) by @mdoelker
* Updated codebase to use PHP 8.0 features by @TavoNiievez
* Don't report test as useless if it failed (fixed bug introduced in alpha1)
* Don't report local test coverage for remote suites (fixed bug introduced in alpha1)
* Moved XmlBuilder class to module-soap

#### 5.0.0-alpha1

* Decoupled test execution and reporting from PHPUnit
* Custom reporters implementing TestListener are no longer supported and must be converted to Extensions
* Tests of all formats are reported as useless if they perform no assertions and `reports_useless_tests` setting is enabled
* Added path_coverage setting to enable path and branch coverage #6158 by @s0lus
* Added optional value to `fail-fast` option (#6275) by @Verest
* Module after and failed hooks are executed in reverse order (#6062) by WillemHoman
* Removed `JSON` and `TAP` loggers
* Removed code coverage blacklist functionality
* Removed deprecated class aliases
  - Codeception\TestCase\Test
  - Codeception\Platform\Group
  - Codeception\Platform\Group
  - Codeception\TestCase
* Introduced strict types in the code base.
* Compatible with PHPUnit 10 only
* Compatible with Symfony 4.4 - 6.0
* Requires PHP 8.0 or higher

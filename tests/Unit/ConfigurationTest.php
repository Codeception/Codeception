<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Configuration;
use Codeception\Exception\ConfigurationException;
use Codeception\Util\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\UnitTestCase;

final class ConfigurationTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Configuration::config(dirname(__DIR__, 2));
        parent::tearDown();
    }

    private function load(string $yaml, array $overrides = []): array
    {
        return Configuration::config($this->write('codeception.yml', $yaml), $overrides);
    }

    public function testFillsInDefaults(): void
    {
        $config = $this->load('');
        self::assertSame(['tests/_output', 'tests/_support', 'tests/_data', 'tests/_envs'], array_map(static fn(string $path) => $config['paths'][$path], ['output', 'support', 'data', 'envs']));
        self::assertSame([false, true, 'Tester'], [$config['settings']['shuffle'], $config['settings']['colors'], $config['actor_suffix']]);
        self::assertSame([], Configuration::suites());
        $this->load('suites: {2: ~}');
        self::assertSame([2 => '2'], Configuration::suites());
    }

    public function testReadsNamesOfEarlierVersions(): void
    {
        $config = $this->load('paths: {tests: checks, helpers: checks/Helper}');
        self::assertSame(['checks/_output', 'checks/Helper', 'checks/_data'], [$config['paths']['output'], $config['paths']['support'], $config['paths']['data']]);
    }

    public function testFilesBuildUponEachOther(): void
    {
        $this->write('shared/base.yml', "extends: root.yml\nactor_suffix: Base\nsettings: {shuffle: true, memory_limit: 1G}");
        $this->write('shared/root.yml', "actor_suffix: Root\nnamespace: Root");
        $this->write('codeception.dist.yml', "extends: shared/base.yml\nsettings: {memory_limit: 2G}\ngroups: {slow: [a]}");
        $config = $this->load("settings: {colors: false}\ngroups: {fast: [b]}", ['settings' => ['shuffle' => false]]);
        self::assertSame(['Base', 'Root', '2G'], [$config['actor_suffix'], $config['namespace'], $config['settings']['memory_limit']]);
        self::assertSame([false, false], [$config['settings']['colors'], $config['settings']['shuffle']]);
        self::assertSame(['slow' => ['a'], 'fast' => ['b']], $config['groups']);
    }

    public function testReadsConstants(): void
    {
        self::assertSame(PHP_INT_MAX, $this->load('settings: {limit: !php/const PHP_INT_MAX}')['settings']['limit']);
    }

    public static function mistakes(): iterable
    {
        yield 'syntax' => ['paths: {', 'Error loading Yaml config'];
        yield 'text' => ['paths', 'is invalid'];
        yield 'itself as a parent' => ['extends: codeception.yml', 'extends itself'];
        yield 'bootstrap' => ['bootstrap: missing.php', 'missing.php'];
        yield 'constant' => ['a: !php/const UNDEFINED', 'Error loading Yaml config'];
        yield 'params' => ['params: [missing.env]', 'missing.env'];
        yield 'placeholder without params' => ["namespace: Shop\ndsn: %DSN%", 'at line 2 (near "dsn: %DSN%")'];
        yield 'placeholder' => ["params: [{HOST: db}]\nhost: %HOST%\ndsn: %DSN%", 'at line 3 (near "dsn: %DSN%")'];
    }

    #[DataProvider('mistakes')]
    public function testExplainsMistakes(string $yaml, string $message): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($message);
        $this->load($yaml);
    }

    public function testSuitesNeedTheirParent(): void
    {
        $this->write('tests/web.suite.yml', 'extends: missing.yml');
        $config = $this->load('');
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('missing.yml does not exist');
        Configuration::suiteSettings('web', $config);
    }

    public function testNeedsAFile(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('could not be found');
        Configuration::config($this->directory() . '/missing.yml');
    }

    public function testExplainsThatAFileIsNotReadable(): void
    {
        chmod($file = $this->write('codeception.yml'), 0);
        is_readable($file) && self::markTestSkipped('This user may read every file');
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage("codeception.yml isn't readable");
        Configuration::config($file);
    }

    public function testAcceptsADirectory(): void
    {
        $this->write('codeception.dist.yml', 'namespace: Shop');
        self::assertSame('Shop', Configuration::config($this->directory())['namespace']);
        self::assertSame(realpath($this->directory()) . DIRECTORY_SEPARATOR, Configuration::projectDir());
    }

    public function testResolvesDirectories(): void
    {
        $this->load('paths: {tests: ./a/../checks, output: /tmp/../tmp, support: checks/Support/}');
        $root = self::slashes(realpath($this->directory()));
        self::assertSame(
            ["$root/checks/", '/tmp/../tmp/', "$root/checks/Support/", "$root/checks/_data/"],
            self::slashes([Configuration::testsDir(), Configuration::outputDir(), Configuration::supportDir(), Configuration::dataDir()]),
        );
    }

    public function testDirectoriesOfTheProjectMayStartWithASlash(): void
    {
        $this->write('checks/_data/file');
        $elsewhere = self::slashes($this->directory()) . '/checks';
        $this->load("paths: {tests: /checks, data: /checks/_data/, support: $elsewhere, envs: /checks/missing}");
        $root = self::slashes(realpath($this->directory()));
        self::assertSame(
            ["$root/checks/", "$root/checks/_data/", "$elsewhere/", '/checks/missing/'],
            self::slashes([Configuration::testsDir(), Configuration::dataDir(), Configuration::supportDir(), Configuration::envsDir()]),
        );
    }

    public function testCreatesTheOutputDirectory(): void
    {
        $this->load('paths: {output: deep/output}');
        self::assertDirectoryExists(Configuration::outputDir());
        $this->write('file');
        $this->load('paths: {output: file/output}');
        $this->expectExceptionMessage("can't be created");
        Configuration::outputDir();
    }

    public function testFindsSuites(): void
    {
        $this->load('suites: {inline: {path: .}, first: {}}');
        foreach (['Web.suite.yml', 'api.suite.dist.yml', 'api.suite.yml', 'notes.yml'] as $file) {
            $this->write("tests/$file");
        }
        self::assertSame(['inline' => 'inline', 'first' => 'first', 'Web' => 'Web', 'api' => 'api'], Configuration::suites());
        $this->expectExceptionMessage("Suite 'mobile' could not be found");
        Configuration::suiteSettings('mobile', Configuration::config());
    }

    public function testFindsSuitesAddedLater(): void
    {
        $config = $this->load('suites: {inline: {}}');
        Configuration::suiteSettings('inline', $config);
        $this->write('tests/late.suite.yml', 'actor: LateTester');
        self::assertSame('LateTester', Configuration::suiteSettings('late', $config)['actor']);
        $this->load('suites: {other: {}}');
        $this->expectExceptionMessage("Suite 'inline' could not be found");
        Configuration::suiteSettings('inline', $config);
    }

    public function testSuitesCombineAllSources(): void
    {
        $this->write('tests/web.suite.dist.yml', "actor: DistTester\nshuffle: true\nmodules: {enabled: [Asserts], config: {Db: {user: suite}}}");
        $this->write('tests/web.suite.yml', "actor: WebTester\npath: pages\nmodules: {enabled: [Db]}\nmemory: '%size%'");
        $config = $this->load(<<<'YAML'
            namespace: \Shop\
            support_namespace: Support
            params: [{size: 5}]
            settings: {backup_globals: true, shuffle: false}
            modules: {enabled: [Filesystem], config: {Db: {user: global, password: global}}}
            YAML);
        $settings = Configuration::suiteSettings('web', $config);
        self::assertSame(['WebTester', true, true, 5], [$settings['actor'], $settings['shuffle'], $settings['backup_globals'], $settings['memory']]);
        self::assertSame(['user' => 'suite', 'password' => 'global'], $settings['modules']['config']['Db']);
        self::assertEqualsCanonicalizing(['Asserts', 'Db', 'Filesystem'], Configuration::modules($settings));
        self::assertSame(self::slashes(realpath($this->directory())) . '/tests/pages/', self::slashes($settings['path']));
        self::assertSame(['Shop', 'Support', 'Shop\Web'], [$settings['namespace'], $settings['support_namespace'], $settings['suite_namespace']]);
        self::assertSame('Shop\Support', Configuration::supportNamespace());
    }

    #[TestWith(['path: .', 'tests/'])]
    #[TestWith(['path: a/b/', 'tests/a/b/'])]
    #[TestWith(['actor: X', 'tests/web/'])]
    #[TestWith(['path: ""', 'tests/web/'])]
    public function testLocatesTests(string $suite, string $expected): void
    {
        $config = $this->load("suites: {web: {{$suite}}}");
        self::assertSame(self::slashes(realpath($this->directory())) . "/$expected", self::slashes(Configuration::suiteSettings('web', $config)['path']));
    }

    public function testSuitesHaveTheirOwnNamespace(): void
    {
        $config = $this->load("namespace: Shop\nsuites: {web: {namespace: Other, class_name: Old}}");
        $settings = Configuration::suiteSettings('web', $config);
        self::assertSame(['Other', 'Other\Web', 'Old'], [$settings['namespace'], $settings['suite_namespace'], $settings['actor']]);
    }

    public function testSuitesInheritTheBootstrapFile(): void
    {
        $config = $this->load("settings: {bootstrap: _bootstrap.php}\nsuites: {web: {}, api: {}, cli: {bootstrap: own.php}}");
        $this->write('tests/web/_bootstrap.php');
        $read = static fn() => array_map(static fn(string $suite) => Configuration::suiteSettings($suite, $config)['bootstrap'], ['web', 'api', 'cli']);
        self::assertSame(['_bootstrap.php', '_bootstrap.php', 'own.php'], $read());
        $this->write('tests/_bootstrap.php');
        self::assertSame(['_bootstrap.php', Configuration::testsDir() . '_bootstrap.php', 'own.php'], $read());
    }

    public function testLoadsTheBootstrapFile(): void
    {
        $this->write('tests/first.php', '<?php \Codeception\Util\Fixtures::add("bootstrap", "loaded");');
        $this->load('bootstrap: first.php');
        self::assertSame('loaded', Fixtures::get('bootstrap'));
    }

    public function testMergesEnvironments(): void
    {
        $this->write('tests/_envs/chrome.dist.yml', "browser: chrome\nsize: small");
        $this->write('tests/_envs/chrome.yml', 'size: large');
        $this->write('tests/_envs/remote/cloud.yml', 'host: %host%');
        $config = $this->load("params: [{host: cloud.test}]\nsuites: {web: {browser: none, env: {dev: {host: localhost}, chrome: {tabs: 2}}}}");
        $read = static fn(?string $env) => array_map(static fn(string $key) => Configuration::suiteSettings('web', $config, $env)[$key] ?? null, ['browser', 'size', 'tabs', 'host', 'current_environment']);
        self::assertSame(['none', null, null, null, null], $read(null));
        self::assertSame(['chrome', 'large', 2, null, 'chrome'], $read('chrome'));
        self::assertSame(['chrome', 'large', 2, 'cloud.test', 'chrome,cloud'], $read('chrome,cloud'));
        self::assertSame(['localhost', 'cloud.test'], [$read('cloud,dev')[3], $read('dev,cloud')[3]]);
        $this->expectExceptionMessage('Environment safari is not defined for suite web');
        $read('safari');
    }

    public function testTheCommandLineWins(): void
    {
        $config = $this->load('suites: {web: {shuffle: false, env: {slow: {shuffle: false}}}}', ['shuffle' => true]);
        self::assertTrue(Configuration::suiteSettings('web', $config, 'slow')['shuffle']);
        $config = Configuration::override(['shuffle' => 'later']);
        self::assertSame('later', Configuration::suiteSettings('web', $config, 'slow')['shuffle']);
        self::assertSame('added', Configuration::append(['note' => 'added'])['note']);
        self::assertSame(['later', 'added'], [Configuration::config()['shuffle'], Configuration::config()['note']]);
    }

    public function testSettingsOfTheCommandLineWinOverSuites(): void
    {
        $config = $this->load('suites: {web: {shuffle: false, env: {slow: {error_level: E_ALL}}}}', ['settings' => ['shuffle' => true, 'error_level' => 'E_ERROR']]);
        $settings = Configuration::suiteSettings('web', $config, 'slow');
        self::assertSame([true, 'E_ERROR'], [$settings['shuffle'], $settings['error_level']]);
    }

    public function testKeepsWhatIsAppendedWhenTheFileIsLoadedAgain(): void
    {
        $yaml = 'namespace: Shop';
        $this->load($yaml);
        Configuration::append(['modules' => ['config' => ['Db' => ['dsn' => 'x']]]]);
        Configuration::append(['note' => 'added']);
        self::assertSame('x', $this->load($yaml, ['settings' => ['colors' => false]])['modules']['config']['Db']['dsn']);
    }

    public function testAllowsPlaceholdersInParents(): void
    {
        $this->write('tests/web.suite.yml', 'extends: %preset%.yml');
        $this->write('tests/base.yml', "actor: Base\nshuffle: false");
        $settings = Configuration::suiteSettings('web', $this->load("params: [{preset: base}]\nsettings: {shuffle: true}"));
        self::assertSame(['Base', false], [$settings['actor'], $settings['shuffle']]);
    }

    public function testFindsSuitesInAnyDirectory(): void
    {
        $this->write('a[b]/tests/web.suite.yml');
        Configuration::config($this->write('a[b]/codeception.yml'));
        self::assertSame(['web' => 'web'], Configuration::suites());
    }

    public static function merges(): iterable
    {
        yield 'maps' => [['a' => ['b' => 1, 'c' => 2]], ['a' => ['b' => 3]], ['a' => ['b' => 3, 'c' => 2]]];
        yield 'lists' => [['a' => [1, 2]], ['a' => [3, 2]], ['a' => [3, 2, 1]]];
        yield 'list instead of a value' => [['a' => 1], ['a' => [2]], ['a' => [2]]];
        yield 'value instead of a map' => [['a' => ['b' => 1]], ['a' => false], ['a' => ['b' => 1]]];
        yield 'empty value' => [['a' => ['b' => 1]], ['a' => null], ['a' => ['b' => 1]]];
        yield 'nothing' => [['a' => ['b' => 1]], [], ['a' => ['b' => 1]]];
    }

    #[DataProvider('merges')]
    public function testMerges(array $base, array $override, array $expected): void
    {
        self::assertSame($expected, Configuration::mergeConfigs($base, $override));
    }

    #[TestWith([['Db', ['REST' => ['url' => '/']], 'Asserts'], ['Db', 'REST', 'Asserts']])]
    #[TestWith([['Db', ['Db' => ['dsn' => '']], 'Cli'], ['Db', 'Cli']])]
    public function testListsModules(array $enabled, array $expected): void
    {
        self::assertSame($expected, Configuration::modules(['modules' => ['enabled' => $enabled]]));
        self::assertNotContains('Db', Configuration::modules(['modules' => ['enabled' => $enabled, 'disabled' => ['Db']]]));
    }

    public function testKnowsEnabledExtensions(): void
    {
        $this->load('extensions: {enabled: [\Shop\Recorder, {Shop\Logger: {level: 1}}]}');
        self::assertTrue(Configuration::isExtensionEnabled('Shop\Recorder'));
        self::assertTrue(Configuration::isExtensionEnabled('\Shop\Logger'));
        self::assertFalse(Configuration::isExtensionEnabled('Shop\Other'));
    }

    public function testFindsIncludedProjects(): void
    {
        foreach (['a/codeception.yml', 'packs/b/codeception.dist.yml', 'packs/b/deep/c/codeception.yml', 'packs/none/readme.md', 'packs/b/vendor/x/codeception.yml', 'packs/b/.cache/codeception.yml'] as $file) {
            $this->write($file);
        }
        $this->load('include: [a, packs/*, missing]');
        $root = self::slashes(realpath($this->directory()));
        self::assertSame(["$root/a", "$root/packs/b", "$root/packs/b/deep/c", "$root/missing"], self::slashes(Configuration::includes()));
    }

    public function testExplainsThatNoProjectIsIncluded(): void
    {
        $this->expectExceptionMessage('could not be found in "packs/*"');
        $this->load('include: [packs/*]');
    }

    public function testKeepsWhatIsLoaded(): void
    {
        $this->load('namespace: First');
        Configuration::$lock = true;
        try {
            self::assertSame('First', $this->load('namespace: Second')['namespace']);
        } finally {
            Configuration::$lock = false;
        }
        self::assertTrue(Configuration::exists());
    }

    public function testResolvesParamsInParams(): void
    {
        $config = $this->load("params: [{host: db.test, port: 3306, dsn: 'mysql://%host%/app', alias: '%port%'}]\nmodules: {config: {Db: {dsn: '%dsn%', port: '%alias%'}}}");
        self::assertSame(['dsn' => 'mysql://db.test/app', 'port' => 3306], $config['modules']['config']['Db']);
    }

    public function testPrefersOverridesOfASuiteToItsFile(): void
    {
        $this->write('tests/web.suite.yml', 'shuffle: false');
        self::assertTrue(Configuration::suiteSettings('web', $this->load('', ['suites' => ['web' => ['shuffle' => true]]]))['shuffle']);
    }

    public function testRefusesAnEmptyOutputDirectory(): void
    {
        $this->load("paths: {output: ''}");
        $this->expectExceptionMessage('Path for output is empty');
        Configuration::outputDir();
    }
}

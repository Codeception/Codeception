<?php

declare(strict_types=1);

namespace Codeception\Coverage;

use Codeception\Stub;
use PHPUnit\Runner\Version as VersionAlias;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Filter as CodeCoverageFilter;

class FilterTest extends \Codeception\Test\Unit
{
    protected \Tests\Support\CodeTester $tester;

    protected Filter $filter;

    protected function _before()
    {
        $driver = Stub::makeEmpty(\SebastianBergmann\CodeCoverage\Driver\Driver::class);
        $this->filter = new Filter(new CodeCoverage($driver, new CodeCoverageFilter()));
    }

    public function testWhitelistFilterApplied()
    {
        $config = [
            'coverage' => [
                'whitelist' => [
                    'include' => [
                        'tests/*',
                        'vendor/*/*Test.php',
                        'src/Codeception/Codecept.php'
                    ],
                    'exclude' => [
                        'tests/Support/CodeTester.php'
                    ]
                ]
            ]
        ];
        $this->filter->whiteList($config);
        $fileFilter = $this->filter->getFilter();
        $this->assertFalse($fileFilter->isExcluded(codecept_root_dir('tests/unit/C3Test.php')));
        $this->assertFalse($fileFilter->isExcluded(codecept_root_dir('src/Codeception/Codecept.php')));
        $this->assertTrue($fileFilter->isExcluded(codecept_root_dir('vendor/guzzlehttp/guzzle/src/Client.php')));
        $this->assertTrue($fileFilter->isExcluded(codecept_root_dir('tests/Support/CodeTester.php')));
        $this->assertTrue(
            $fileFilter->isExcluded(
                codecept_root_dir('tests/unit.suite.yml')
            ),
            'tests/unit.suite.yml appears in file list'
        );
    }

    public function testShortcutFilter()
    {
        $config = ['coverage' => [
            'include' => ['tests/*'],
            'exclude' => ['tests/Support/CodeTester.php']
        ]];
        $this->filter->whiteList($config);
        $fileFilter = $this->filter->getFilter();
        $this->assertFalse($fileFilter->isExcluded(codecept_root_dir('tests/unit/C3Test.php')));
        $this->assertTrue($fileFilter->isExcluded(codecept_root_dir('tests/Support/CodeTester.php')));
    }

    public function testWhitelistIncludeFilterApplied()
    {
        $config = [
            'coverage' => [
                'whitelist' => [
                    'include' => [
                        'tests/*',
                        'vendor/*/*Test.php',
                        'src/Codeception/Codecept.php'
                    ],
                ]
            ]
        ];
        $this->filter->whiteList($config);
        $fileFilter = $this->filter->getFilter();
        $this->assertFalse($fileFilter->isExcluded(codecept_root_dir('tests/unit/C3Test.php')));
        $this->assertFalse($fileFilter->isExcluded(codecept_root_dir('src/Codeception/Codecept.php')));
        $this->assertFalse($fileFilter->isExcluded(codecept_root_dir('tests/Support/CodeTester.php')));
        $this->assertTrue($fileFilter->isExcluded(codecept_root_dir('vendor/guzzlehttp/guzzle/src/Client.php')));
        $this->assertTrue(
            $fileFilter->isExcluded(
                codecept_root_dir('tests/unit.suite.yml')
            ),
            'tests/unit.suite.yml appears in file list'
        );
    }

    public function testExcludeWithoutInclude()
    {
        if (VersionAlias::series() < 11) {
            $this->markTestSkipped('exclude without include is only supported on PHPUnit 11+');
        }

        $this->filter->whiteList(['coverage' => ['exclude' => ['tests/*']]]);
        $fileFilter = $this->filter->getFilter();
        $this->assertFalse($fileFilter->isEmpty(), 'all project files should be included');
        $this->assertFalse($fileFilter->isExcluded(realpath(codecept_root_dir('src/Codeception/Codecept.php'))));
        $this->assertFalse($fileFilter->isExcluded(realpath(codecept_root_dir('app.php'))), 'file in the project root');
        $this->assertTrue($fileFilter->isExcluded(realpath(codecept_root_dir('tests/unit/C3Test.php'))));
        $this->assertTrue($fileFilter->isExcluded(realpath(codecept_root_dir('vendor/autoload.php'))), 'vendor is left out');
    }

    public function testIncludePatternWithoutDirectory()
    {
        $this->filter->whiteList(['coverage' => ['include' => ['*.php']]]);
        $fileFilter = $this->filter->getFilter();
        $this->assertFalse($fileFilter->isExcluded(realpath(codecept_root_dir('app.php'))));
        $this->assertFalse($fileFilter->isExcluded(realpath(codecept_root_dir('src/Codeception/Codecept.php'))), 'patterns are recursive');
        $this->assertTrue($fileFilter->isExcluded(realpath(codecept_root_dir('codeception.yml'))));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Coverage;

use Codeception\Exception\ModuleException;
use Codeception\Internal\Coverage;
use Codeception\Internal\RemoteCoverage;
use Codeception\Lib\Console\Output;
use Codeception\Lib\Interfaces\Remote;
use Codeception\Lib\Interfaces\Web;
use Codeception\Module;
use Tests\Support\UnitTestCase;

final class RemoteCoverageTest extends UnitTestCase
{
    public function testNeedsAModuleWithCookies(): void
    {
        $container = self::container();
        $container->mock('Phone', new class ($container) extends Module implements Remote {
            public function amOnSubdomain(string $subdomain): void
            {
            }

            public function amOnUrl(string $url): void
            {
            }

            public function _getUrl(): string
            {
                return 'http://localhost';
            }
        });
        $coverage = Coverage::create(['coverage' => 'coverage.serialized'], new Output([]));
        self::assertNull(RemoteCoverage::create($container, ['coverage' => ['enabled' => false]], $coverage));
        $this->expectException(ModuleException::class);
        $this->expectExceptionMessage('Remote code coverage needs cookies, so the module has to implement ' . Web::class);
        RemoteCoverage::create($container, ['coverage' => ['enabled' => true]], $coverage);
    }
}

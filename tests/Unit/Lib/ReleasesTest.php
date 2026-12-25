<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use Codeception\Lib\SelfUpdate\GithubReleaseStrategy;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\UnitTestCase;

final class ReleasesTest extends UnitTestCase
{
    private const array RELEASES = [
        ['version' => '50.0.0'],
        ['version' => '6.0.0', 'require' => ['php' => '^8.4']],
        ['version' => '5.10.0', 'require' => ['php' => '>=8.2 <9.0']],
        ['version' => 'v5.9.1', 'require' => ['php' => '^8.3 || ^9.0']],
        ['version' => '5.9.0-beta', 'require' => ['php' => '^8.0']],
        ['version' => 'dev-main'],
        ['version' => '5.2.0'],
        ['version' => '5.1.0', 'require' => ['php' => '^7.4 | ^8.0']],
    ];

    #[TestWith(['5.1.0', '8.4.1', ['5.10.0', 'v5.9.1', '5.2.0']])]
    #[TestWith(['5.1.0', '8.2.0', ['5.10.0', '5.2.0']])]
    #[TestWith(['5.0.0', '7.4.0', ['5.2.0', '5.1.0']])]
    #[TestWith(['5.0.0', '9.0.0', ['v5.9.1', '5.2.0']])]
    #[TestWith(['5.10.0', '8.4.0', []])]
    #[TestWith(['4.0.0', '8.4.0', []])]
    public function testFindsUpdates(string $current, string $php, array $expected): void
    {
        self::assertSame($expected, GithubReleaseStrategy::findUpdates(self::RELEASES, $current, $php));
    }

    #[TestWith(['~8.4.0 || ~8.5.0', '8.4.1', true])]
    #[TestWith(['~8.4.0 || ~8.5.0', '8.5.0', true])]
    #[TestWith(['~8.4.0 || ~8.5.0', '8.6.0', false])]
    #[TestWith(['~8.4.0', '8.3.9', false])]
    #[TestWith(['~8.4.2', '8.4.1', false])]
    #[TestWith(['~8.4', '8.5.0', true])]
    #[TestWith(['~8.4', '8.3.0', false])]
    #[TestWith(['~8.4', '9.0.0', false])]
    #[TestWith(['~8', '8.5.0', true])]
    #[TestWith(['8.4.*', '8.4.1', true])]
    #[TestWith(['8.4.*', '8.40.0', false])]
    #[TestWith(['8.4.* || 8.5.*', '8.5.3', true])]
    #[TestWith(['8.*', '9.0.0', false])]
    public function testUnderstandsConstraints(string $constraint, string $php, bool $fits): void
    {
        self::assertSame($fits ? ['6.1.0'] : [], GithubReleaseStrategy::findUpdates([['version' => '6.1.0', 'require' => ['php' => $constraint]]], '6.0.0', $php));
    }

    public function testReadsMinifiedMetadata(): void
    {
        self::assertSame([
            ['version' => '2', 'require' => ['php' => '^8'], 'type' => 'library'],
            ['version' => '1', 'require' => ['php' => '^8']],
        ], GithubReleaseStrategy::expandMinified([['version' => '2', 'require' => ['php' => '^8'], 'type' => 'library'], ['version' => '1', 'type' => '__unset']]));
    }
}

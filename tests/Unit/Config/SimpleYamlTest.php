<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use Codeception\Internal\Config\SimpleYaml;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\UnitTestCase;

final class SimpleYamlTest extends UnitTestCase
{
    private const string TYPICAL = <<<'YAML'
        # comment
        namespace: Tests
        paths:
            tests: tests # another one
            output: 'tests/_output'
        settings:
            memory_limit: 1024M
            colors: true
            shuffle: false
            error_level: E_ALL & ~E_DEPRECATED

        modules:
            enabled:
                - Asserts
                - \Helper\Unit
                - PhpBrowser:
                    url: http://localhost:8000/a?b=c
                    timeout: 5
                  part: "a b"
                - Db
            config: {}
        include: [src/*, packages/a]
        extensions: []
        YAML;

    public function testReadsWhatIsTypical(): void
    {
        self::assertSame(Yaml::parse(self::TYPICAL), SimpleYaml::parse(self::TYPICAL));
    }

    #[TestWith(['a: ~'])]
    #[TestWith(['a: True'])]
    #[TestWith(['a: [true, b]'])]
    #[TestWith(['a: 1.5'])]
    #[TestWith(['a: 010'])]
    #[TestWith(['a: 2020-01-01'])]
    #[TestWith(["a: |\n    b"])]
    #[TestWith(['a: %param%'])]
    #[TestWith(['a: *b'])]
    #[TestWith(["a: 'it''s'"])]
    #[TestWith(['a: "\n"'])]
    #[TestWith(["a: b\n  c"])]
    #[TestWith(["a:\n- b"])]
    #[TestWith(["a: 1\na: 2"])]
    #[TestWith(['a: b: c'])]
    #[TestWith(["a:\n    - b\n    c: d"])]
    #[TestWith(["a:\n    b: 1\n  c: 2"])]
    #[TestWith(['  a: 1'])]
    #[TestWith(["a: 1\r\nb: 2"])]
    #[TestWith(["a:\tb"])]
    #[TestWith(['text'])]
    #[TestWith([''])]
    public function testLeavesTheRestToSymfony(string $yaml): void
    {
        self::assertNull(SimpleYaml::parse($yaml));
    }

    public function testAgreesWithSymfony(): void
    {
        $randomizer = new \Random\Randomizer(new \Random\Engine\Mt19937(6));
        $texts = ['b', '0', '15', '64M', '64Mb', '1e3', 'true', 'null', 'False', "'x y'", '"#"', '[]', '{}', '[a, b]', '[a,b]', '../a', '\A\B', 'a: b', 'a:b', 'a # b', 'a#b', 'a  b', '- a', '~', '', ' ', '&a', 'E_ALL & ~E_NOTICE', '*.php', 'src/*', 'a:', "'a' b", '# a'];
        $accepted = 0;
        for ($i = 0; $i < 5000; $i++) {
            $lines = [];
            $indent = 0;
            for ($count = $randomizer->getInt(1, 6); $count > 0; $count--) {
                $text = $texts[$randomizer->getInt(0, count($texts) - 1)];
                $key = 'abcd'[$randomizer->getInt(0, 3)];
                $lines[] = str_repeat(' ', $indent) . match ($randomizer->getInt(0, 5)) {
                    0, 1 => "$key:",
                    2, 3 => "$key: $text",
                    4 => "- $text",
                    5 => "- $key: $text",
                };
                $indent = max(0, $indent + 2 * $randomizer->getInt(-1, 1));
            }
            $yaml = implode("\n", $lines);
            if (($config = SimpleYaml::parse($yaml)) !== null) {
                try {
                    self::assertSame(Yaml::parse($yaml), $config, $yaml);
                } catch (ParseException $e) {
                    self::fail("Must not be accepted: {$e->getMessage()}\n$yaml");
                }
                $accepted++;
            }
        }
        self::assertGreaterThan(100, $accepted);
    }
}

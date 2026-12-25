<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use Codeception\Internal\Config\Params;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Yaml\Exception\ParseException;
use Tests\Support\UnitTestCase;

final class ParamsTest extends UnitTestCase
{
    private const array PARAMS = ['host' => 'db', 'port' => 3306, 'debug' => false, 'nothing' => null, 'db' => ['user' => 'root', 'ports' => [1, 2]], 'a.b' => 'flat'];

    public static function values(): iterable
    {
        yield 'type is kept' => ['%port%', 3306];
        yield 'false' => ['%debug%', false];
        yield 'null' => ['%nothing%', null];
        yield 'array' => ['%db%', self::PARAMS['db']];
        yield 'nested' => ['%db.user%', 'root'];
        yield 'item of a list' => ['%db.ports.1%', 2];
        yield 'name with a dot comes first' => ['%a.b%', 'flat'];
        yield 'within text' => ['mysql:host=%host%;port=%port%', 'mysql:host=db;port=3306'];
        yield 'unknown' => ['%unknown%', '%unknown%'];
        yield 'unknown within text' => ['x %unknown% %db.none%', 'x %unknown% %db.none%'];
        yield 'item of a text' => ['%host.name%', '%host.name%'];
        yield 'array within text' => ['x %db%', 'x %db%'];
        yield 'percentage' => ['100% of 20%', '100% of 20%'];
        yield 'other types' => [[1, true, null], [1, true, null]];
        yield 'deep' => [['a' => ['b' => '%host%']], ['a' => ['b' => 'db']]];
    }

    #[DataProvider('values')]
    public function testReplacesPlaceholders(mixed $config, mixed $expected): void
    {
        self::assertSame($expected, Params::apply($config, self::PARAMS));
    }

    public static function yaml(): iterable
    {
        yield 'value' => ['a: %host%', 'db'];
        yield 'type' => ["a: %port% # default\n", 3306];
        yield 'type of a string' => ['a: [%number%, %flag%, %list%, %none%]', [80, false, ['x', 'y'], null]];
        yield 'quoted string' => ["a: ['%number%', \"%flag%\"]", ['80', 'false']];
        yield 'string that is no YAML' => ['a: %password%', '@pass: [word'];
        yield 'inline map' => ['a: {b: %host%, c: %debug%}', ['b' => 'db', 'c' => false]];
        yield 'list' => ["a:\n  - %db.ports%", [[1, 2]]];
        yield 'start of a text' => ['a: %host%/%db.user%', 'db/root'];
        yield 'middle of a text' => ['a: php -S %host%', 'php -S db'];
        yield 'item with spaces' => ['a: [run %host%, x]', ['run db', 'x']];
        yield 'quoted text' => ["a: 'x: %host%, y'", 'x: db, y'];
        yield 'text in double quotes' => ['a: "host %host%, port %port%"', 'host db, port 3306'];
        yield 'block' => ["a: |\n  server: %host%\n  port %port%\n", "server: db\nport 3306\n"];
        yield 'null within a text' => ['a: "x%nothing%"', 'x'];
        yield 'unknown and quoted' => ["a: ['%unknown%', \"%unknown%\"]", ['%unknown%', '%unknown%']];
        yield 'unknown within a text' => ['a: php -S %unknown%', 'php -S %unknown%'];
        yield 'unknown in a block' => ["a: |\n  %unknown%\n  x\n", "%unknown%\nx\n"];
        yield 'unknown in a comment' => ['a: 1 # %unknown%', 1];
    }

    #[RunInSeparateProcess]
    public function testPassesTheEnvironmentToProcesses(): void
    {
        $_ENV = ['DB_NAME' => 'test', 'NO_PASSWORD' => '', 'PATH' => 'own', 'SYMFONY_DOTENV_VARS' => 'DB_NAME', 'list' => ['x']];
        putenv('INHERITED=');
        $environment = Params::environment();
        foreach (['DB_NAME=test', 'NO_PASSWORD=', 'PATH=own', 'INHERITED='] as $variable) {
            self::assertContains($variable, $environment);
        }
        self::assertCount(count(array_unique([...array_keys(getenv()), 'DB_NAME', 'NO_PASSWORD', 'PATH'])), $environment);
    }

    #[DataProvider('yaml')]
    public function testReplacesPlaceholdersOfYaml(string $yaml, mixed $expected): void
    {
        $params = self::PARAMS + ['number' => '80', 'flag' => 'false', 'list' => '[x, y]', 'none' => 'null', 'password' => '@pass: [word'];
        self::assertSame(['a' => $expected], Params::parseYaml($yaml, $params));
    }

    #[TestWith(['a: %unknown%'])]
    #[TestWith(['a: %host.name%'])]
    #[TestWith(['a: [%host%, %unknown%]'])]
    #[TestWith(["a:\n  - %unknown%/x"])]
    public function testRefusesUnquotedPlaceholdersOfUnknownParams(string $yaml): void
    {
        self::assertIsArray(Params::parseYaml($yaml, null));
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('The reserved indicator "%" cannot start a plain scalar');
        Params::parseYaml($yaml, self::PARAMS);
    }

    public function testReplacesPlaceholdersInKeys(): void
    {
        self::assertSame(['db' => 1, 5 => 2], Params::parseYaml("%host%: 1\n5: 2", self::PARAMS));
    }

    #[RunInSeparateProcess]
    public function testCombinesSources(): void
    {
        $env = $this->write('.env', "SHOP_HOST=file\nSHOP_USER=davert\n");
        self::assertSame(['SHOP_HOST' => 'inline', 'SHOP_USER' => 'davert'], Params::load([$env, ['SHOP_HOST' => 'inline']]));
        self::assertSame(['file', 'davert'], [$_ENV['SHOP_HOST'], $_SERVER['SHOP_USER']]);
    }

    #[RunInSeparateProcess]
    public function testLaterEnvironmentFilesOverrideEarlierOnes(): void
    {
        $_SERVER['SHOP_TOKEN'] = $_ENV['SHOP_TOKEN'] = 'real';
        Params::load([$this->write('.env', "SHOP_DATABASE=main\nSHOP_TOKEN=file"), $this->write('.env.test', 'SHOP_DATABASE=test')]);
        self::assertSame(['test', 'test', 'real'], [$_ENV['SHOP_DATABASE'], $_SERVER['SHOP_DATABASE'], $_SERVER['SHOP_TOKEN']]);
        self::assertStringEndsWith('SHOP_DATABASE', $_SERVER['SYMFONY_DOTENV_VARS']);
    }
}

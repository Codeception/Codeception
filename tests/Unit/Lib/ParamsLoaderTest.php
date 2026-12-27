<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use Codeception\Exception\ConfigurationException;
use Codeception\Lib\ParamsLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\UnitTestCase;

final class ParamsLoaderTest extends UnitTestCase
{
    public static function files(): iterable
    {
        yield 'PHP' => ['params.php', '<?php return ["host" => "db", "port" => 3306];', ['host' => 'db', 'port' => 3306]];
        yield 'YAML' => ['params.yml', "host: db\nport: 3306\nversion: !php/const PHP_MAJOR_VERSION\n", ['host' => 'db', 'port' => 3306, 'version' => PHP_MAJOR_VERSION]];
        yield 'YAML of Symfony' => ['services.yaml', "parameters: {host: db}\nservices: {}\n", ['host' => 'db']];
        yield 'empty YAML' => ['params.yml', '', []];
        yield 'JSON' => ['params.json', '{"host": "db", "ports": [1, 2]}', ['host' => 'db', 'ports' => [1, 2]]];
        yield 'empty INI' => ['params.ini', '', []];
        yield 'INI' => ['params.ini', "[database]\nhost = db\n[cache]\nttl = 5\n", ['host' => 'db', 'ttl' => '5']];
        yield 'environment file' => ['.env', "HOST=db\n", ['HOST' => 'db']];
        yield 'environment file with references' => ['.env', "SHOP=\"books\"\n\n# comment\nSHOP_URL=\"\${SHOP}.test\"\n", ['SHOP' => 'books', 'SHOP_URL' => 'books.test']];
        yield 'environment file of a stage' => ['shop.env.testing', "HOST=db\n", ['HOST' => 'db']];
    }

    #[DataProvider('files')]
    public function testReadsFile(string $name, string $content, array $expected): void
    {
        self::assertSame($expected, ParamsLoader::load($this->write($name, $content)));
    }

    public function testReadsTypesOfXml(): void
    {
        $file = $this->write('params.xml', <<<'XML'
            <params>
                <parameter key="text">1</parameter>
                <parameter key="count" type="integer">1</parameter>
                <parameter key="ratio" type="double">1.5</parameter>
                <parameter key="on" type="bool">yes</parameter>
                <parameter key="off" type="boolean">false</parameter>
                <parameter key="version" type="constant">PHP_MAJOR_VERSION</parameter>
                <short>brief</short>
                <parameter key="list" type="collection">
                    <parameter>first</parameter>
                    <parameter type="collection"><parameter key="deep" type="int">2</parameter></parameter>
                </parameter>
            </params>
            XML);
        self::assertSame([
            'text' => '1',
            'count' => 1,
            'ratio' => 1.5,
            'on' => true,
            'off' => false,
            'version' => PHP_MAJOR_VERSION,
            'short' => 'brief',
            'list' => ['first', ['deep' => 2]],
        ], ParamsLoader::load($file));
    }

    #[TestWith(['params.xml', '<p><parameter key="debug" type="bool">perhaps</parameter></p>', "Invalid boolean value 'perhaps' for parameter 'debug'"])]
    #[TestWith(['params.xml', '<p>', 'not well-formed'])]
    #[TestWith(['params.xml', '<p><debug type="bool">perhaps</debug></p>', "Invalid boolean value 'perhaps' for parameter 'debug'"])]
    #[TestWith(['params.txt', 'a=1', "isn't supported"])]
    #[TestWith(['params.php', '<?php return 5;', "params.php\nIt doesn't contain an array"])]
    #[TestWith(['params.json', '{', 'params.json'])]
    #[TestWith(['params.yml', 'a: [', 'params.yml'])]
    #[TestWith(['params.ini', 'a = "', "params.ini\nsyntax error"])]
    #[TestWith(['throwing.php', '<?php throw new Exception("no database");', "throwing.php\nno database"])]
    #[TestWith(['.env', "A=1\nMY KEY=2", 'at line 2'])]
    public function testExplainsWhatIsWrong(string $name, string $content, string $message): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($message);
        ParamsLoader::load($this->write($name, $content));
    }

    #[TestWith(['params.json'])]
    #[TestWith(['.env'])]
    public function testExplainsThatAFileIsNotReadable(string $name): void
    {
        chmod($file = $this->write($name), 0);
        is_readable($file) && self::markTestSkipped('This user may read every file');
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage("$name isn't readable");
        ParamsLoader::load($file);
    }

    public function testRequiresTheFile(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('missing.yml');
        ParamsLoader::load('missing.yml');
    }

    public function testAcceptsValuesThemselves(): void
    {
        self::assertSame(['a' => 1], ParamsLoader::load(['a' => 1]));
    }

    #[TestWith(['env'])]
    #[TestWith(['environment'])]
    #[RunInSeparateProcess]
    public function testReadsTheEnvironment(string $source): void
    {
        putenv('PROCESS_VARIABLE=one');
        $_ENV['PHP_VARIABLE'] = 'two';
        $params = ParamsLoader::load($source);
        self::assertSame(['one', 'two'], [$params['PROCESS_VARIABLE'], $params['PHP_VARIABLE']]);
        $_SERVER['PROCESS_VARIABLE'] = 'changed';
        $params = ParamsLoader::load($source);
        unset($_SERVER['PROCESS_VARIABLE'], $_ENV['PHP_VARIABLE']);
        self::assertSame('changed', $params['PROCESS_VARIABLE']);
    }

    #[RunInSeparateProcess]
    public function testKnowsVariablesThatAFileReplaces(): void
    {
        eval('namespace Dotenv\Repository; class RepositoryBuilder { static function createWithDefaultAdapters() { return new self(); } function make() { return $this; } }');
        eval('namespace Dotenv; class Dotenv { static function create($repository, $path, $name) { $file = new self(); $file->values = parse_ini_file("$path/$name"); return $file; } public $values; function load() { $_SERVER = $this->values + $_SERVER; return $this->values; } }');
        $_SERVER['STAGE'] = 'real';
        self::assertSame(['STAGE' => 'file', 'OTHER' => 'one'], ParamsLoader::load($this->write('.env', "STAGE=file\nOTHER=one")));
        $params = ParamsLoader::load('env');
        self::assertSame(['real', 'one'], [$params['STAGE'], $params['OTHER']]);
        ParamsLoader::load($this->write('.env.next', "STAGE=next\nOTHER=two"));
        $params = ParamsLoader::load('env');
        self::assertSame(['real', 'two'], [$params['STAGE'], $params['OTHER']]);
    }

    public function testReadsPhpOnlyOnce(): void
    {
        $file = $this->write('params.php', '<?php function defined_with_the_params() {} return ["a" => 1];');
        self::assertSame([['a' => 1], ['a' => 1]], [ParamsLoader::load($file), ParamsLoader::load($file)]);
    }
}

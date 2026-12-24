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
        yield 'INI' => ['params.ini', "[database]\nhost = db\n[cache]\nttl = 5\n", ['host' => 'db', 'ttl' => '5']];
        yield 'environment file' => ['.env', "HOST=db\n", ['HOST' => 'db']];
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
    #[TestWith(['params.txt', 'a=1', "isn't supported"])]
    #[TestWith(['params.php', '<?php return 5;', "params.php\nIt doesn't contain an array"])]
    #[TestWith(['params.json', '{', 'params.json'])]
    #[TestWith(['params.yml', 'a: [', 'params.yml'])]
    #[TestWith(['params.ini', 'a = "', 'params.ini'])]
    #[TestWith(['.env', "A=1\nMY KEY=2", 'Invalid variable after line 1 of the environment file: MY KEY'])]
    #[TestWith(['.env', 'A="b', 'Invalid variable'])]
    public function testExplainsWhatIsWrong(string $name, string $content, string $message): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($message);
        ParamsLoader::load($this->write($name, $content));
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

    public static function variables(): iterable
    {
        yield 'plain' => ['A=b c', 'b c'];
        yield 'spaces' => ['  A =  b  ', 'b'];
        yield 'exported' => ['export A=b', 'b'];
        yield 'empty' => ['A=', ''];
        yield 'commented out' => ["#A=b\nA=c", 'c'];
        yield 'comment after the value' => ['A=b # why', 'b'];
        yield 'comment instead of the value' => ['A= # why', ''];
        yield 'comment right after the sign' => ['A=#why', ''];
        yield 'hash that belongs to the value' => ['A=b#c', 'b#c'];
        yield 'equals sign' => ['A=b=c', 'b=c'];
        yield 'double quotes' => ['A="b # \"c\"\n" # why', "b # \"c\"\n"];
        yield 'several lines' => ["A=\"b\nc\"", "b\nc"];
        yield 'reference' => ["B=x\nA=\"\${B}y\"", 'xy'];
        yield 'reference without braces' => ["B=x\nA=\$B/y", 'x/y'];
        yield 'unknown reference' => ['A=${UNKNOWN_VARIABLE}y', 'y'];
        yield 'single quotes are literal' => ["B=x\nA='\${B} # \\n'", '${B} # \n'];
        yield 'escaped reference' => ['A="pa\$word"', 'pa$word'];
        yield 'other escapes' => ['A="\d\\\\"', '\d\\'];
        yield 'long value' => ['A="' . str_repeat('x', 50000) . '"', str_repeat('x', 50000)];
        yield 'byte order mark' => ["\u{FEFF}A=b", 'b'];
        yield 'Windows' => ["A=b\r\nB=c\r\n", 'b'];
    }

    #[DataProvider('variables')]
    public function testReadsVariable(string $content, string $expected): void
    {
        self::assertSame($expected, ParamsLoader::parseDotenv($content)['A']);
    }

    #[TestWith(['.env', true])]
    #[TestWith(['config/.env.testing', true])]
    #[TestWith(['env', false])]
    #[TestWith(['params.yml', false])]
    #[TestWith([['.env'], false])]
    public function testRecognizesEnvironmentFiles(string|array $source, bool $expected): void
    {
        self::assertSame($expected, ParamsLoader::isDotenv($source));
    }
}

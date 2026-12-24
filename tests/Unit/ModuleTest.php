<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Example;
use Codeception\Exception\ExtensionException;
use Codeception\Exception\ModuleConfigException;
use Codeception\Exception\ModuleConflictException;
use Codeception\Exception\ModuleException;
use Codeception\Exception\ModuleRequireException;
use Codeception\Exception\TestParseException;
use Codeception\Exception\ThrowableWrapper;
use Codeception\Lib\Connector\Shared\PhpSuperGlobalsConverter;
use Codeception\Lib\Interfaces\RequiresPackage;
use Codeception\Module;
use Codeception\Module\Asserts;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Support\UnitTestCase;

final class ModuleTest extends UnitTestCase
{
    public function testHasAConfiguration(): void
    {
        $module = new UrlModule(self::container(), ['url' => '/']);
        self::assertSame([['timeout' => 5, 'url' => '/'], '/', null, true], [$module->_getConfig(), $module->_getConfig('url'), $module->_getConfig('other'), $module->_hasRequiredFields()]);
        $module->_reconfigure(['timeout' => 1]);
        $module->_reconfigure(['url' => '/a']);
        self::assertSame([['timeout' => 5, 'url' => '/a'], 2], [$module->_getConfig(), $module->changes], 'Each change starts from the original configuration');
        $module->_resetConfig();
        self::assertSame('/', $module->_getConfig('url'));
    }

    public function testNeedsRequiredFields(): void
    {
        $this->expectException(ModuleConfigException::class);
        $this->expectExceptionMessage('Options: url are required');
        new UrlModule(self::container(), []);
    }

    public function testNeedsPackages(): void
    {
        $this->expectException(ModuleException::class);
        $this->expectExceptionMessageMatches('~Shop\\\\Client\. .*composer require --dev shop/client$~');
        new ClientModule(self::container(), []);
    }

    public function testKnowsOtherModules(): void
    {
        $container = self::container();
        $url = new UrlModule($container);
        $container->mock('Client', $client = new ClientModule($container));
        self::assertSame([$client, true, false], [$url->other('Client'), $url->has('Client'), $url->has('Db')]);
    }

    public function testRestoresTheWholeConfiguration(): void
    {
        $module = new UrlModule(self::container());
        $module->forgetUrl();
        $module->_resetConfig();
        self::assertSame(['timeout' => 5, 'url' => null], $module->_getConfig());
    }

    public function testHelpsWithDebugging(): void
    {
        $module = new UrlModule(self::container(), ['url' => '/']);
        self::assertSame(['äb', 'ä'], [$module->shortenMessage('äb'), $module->shortenMessage('äb', 1)]);
        self::assertSame(['a' => [null, 1, '/x']], $module->scalarizeArray(['a' => [null, 1, new \SplFileInfo('/x')]]));
        self::assertSame([], $module->getModules());
        $module->debugSection('Request', ['name' => 'ü', 'path' => 'a/b']);
        self::assertSame(['[Request] {"name":"ü","path":"a/b"}'], $module->messages);
    }

    public function testExceptionsTellWhereTheyComeFrom(): void
    {
        self::assertSame('Db: no connection', new ModuleException('Codeception\Module\Db', 'no connection')->getMessage());
        self::assertSame(self::class . ': x', new ModuleException($this, 'x')->getMessage());
        self::assertStringStartsWith("Db module is not configured!\n \nurl", new ModuleConfigException('Codeception\Module\Db', 'url')->getMessage());
        self::assertStringStartsWith(self::class . ' module is not', new ModuleConfigException($this, 'url')->getMessage());
        self::assertSame("Asserts module is not configured!\n \nurl", new ModuleConfigException(new Asserts(self::container()), 'url')->getMessage());
        self::assertStringStartsWith("[Db] module requirements not met", new ModuleRequireException('Db', 'x')->getMessage());
        self::assertStringStartsWith('A module conflicts with ' . self::class, new ModuleConflictException('A', $this)->getMessage());
        self::assertSame("Logger\n\nx", new ExtensionException('Logger', 'x')->getMessage());
        self::assertSame("Couldn't parse test 'A.php' on line 5\nx", new TestParseException('A.php', 'x', 5)->getMessage());
        self::assertSame("Couldn't parse test 'A.php'\nx", new TestParseException('A.php', 'x')->getMessage());
        $wrapper = new ThrowableWrapper($error = new \TypeError('x', 3));
        self::assertSame(['TypeError: x', 3, $error, $error->getLine()], [$wrapper->getMessage(), $wrapper->getCode(), $wrapper->getPrevious(), $wrapper->getLine()]);
    }

    public function testExamplesNoticeTypos(): void
    {
        $example = new Example(['name' => 'davert', 'nothing' => null]);
        self::assertSame(['davert', null, 2], [$example['name'], $example['nothing'], count($example)]);
        self::assertTrue(isset($example['nothing']));
        $this->expectException(AssertionFailedError::class);
        $example['nmae'];
    }

    public function testRequestsLookLikePhpsOwn(): void
    {
        $converter = new class () {
            use PhpSuperGlobalsConverter {
                remapFiles as public;
                remapRequestParameters as public;
            }
        };
        $file = static fn(string $name) => ['name' => $name, 'type' => 't', 'tmp_name' => "/$name", 'error' => 0, 'size' => 1];
        self::assertSame(['my_file' => $file('a')], $converter->remapFiles(['my file' => $file('a'), 'text' => 'x']));
        self::assertSame(['docs' => [
            'name' => ['a', 'deep' => ['b']],
            'type' => ['t', 'deep' => ['t']],
            'tmp_name' => ['/a', 'deep' => ['/b']],
            'error' => [0, 'deep' => [0]],
            'size' => [1, 'deep' => [1]],
        ]], $converter->remapFiles(['docs' => [$file('a'), 'deep' => [$file('b')]]]));
        self::assertSame(['user_name' => '1', 'list' => ['a', '1']], $converter->remapRequestParameters(['user.name' => 1, 'list' => ['a', true], 'none' => null]));
    }
}

class UrlModule extends Module
{
    protected array $config = ['timeout' => 5];

    protected array $requiredFields = ['url'];

    public int $changes = 0;

    protected function onReconfigure(): void
    {
        $this->changes++;
    }

    public function forgetUrl(): void
    {
        $this->backupConfig['url'] = null;
    }

    public function other(string $name): Module
    {
        return $this->getModule($name);
    }

    public function has(string $name): bool
    {
        return $this->hasModule($name);
    }

    public function shortenMessage(string $message, int $chars = 150): string
    {
        return parent::shortenMessage($message, $chars);
    }

    public function scalarizeArray(array $array): array
    {
        return parent::scalarizeArray($array);
    }

    public function getModules(): array
    {
        return parent::getModules();
    }

    public array $messages = [];

    public function debugSection(string $title, mixed $msg): void
    {
        parent::debugSection($title, $msg);
    }

    protected function debug(mixed $message): void
    {
        $this->messages[] = $message;
    }
}

class ClientModule extends Module implements RequiresPackage
{
    public function _requires(): array
    {
        return ['Shop\Client' => 'shop/client', \ArrayObject::class => 'none'];
    }
}

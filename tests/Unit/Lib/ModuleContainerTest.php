<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use Codeception\Exception\ConfigurationException;
use Codeception\Exception\ModuleConfigException;
use Codeception\Exception\ModuleConflictException;
use Codeception\Exception\ModuleException;
use Codeception\Exception\ModuleRequireException;
use Codeception\Lib\Interfaces\ConflictsWithModule;
use Codeception\Lib\Interfaces\DependsOnModule;
use Codeception\Lib\Interfaces\PartedModule;
use Codeception\Lib\ModuleContainer;
use Codeception\Module;
use Codeception\Module\Asserts;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\UnitTestCase;

final class ModuleContainerTest extends UnitTestCase
{
    public function testFindsModulesByShortAndFullName(): void
    {
        $container = self::container();
        $asserts = $container->create('Asserts');
        self::assertInstanceOf(Asserts::class, $asserts);
        self::assertSame($asserts, $container->create(Asserts::class));
        self::assertSame($asserts, $container->getModule('Asserts'));
        self::assertSame($asserts, $container->getModule(Asserts::class));
        self::assertSame(['Asserts' => $asserts], $container->all());
        self::assertSame($asserts, $container->moduleForAction('assertSame'));
        self::assertNull($container->moduleForAction('unknownAction'));
        self::assertFalse($container->hasModule('Db'));
    }

    public function testSuggestsWhatMayHaveBeenMeant(): void
    {
        $container = self::container();
        $container->create('Asserts');
        $this->expectException(ModuleException::class);
        $this->expectExceptionMessage("Module Assert couldn't be connected (did you mean 'Asserts'?)");
        $container->getModule('Assert');
    }

    #[DataProvider('missingModules')]
    public function testTellsHowToGetMissingModules(string $name, string $hint): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($hint);
        self::container()->create($name);
    }

    public static function missingModules(): iterable
    {
        yield 'official' => ['MongoDb', 'composer require codeception/module-mongodb --dev'];
        yield 'official with an unusual name' => ['REST', 'composer require codeception/module-rest --dev'];
        yield 'helper' => ['\Helper\Missing', 'Check that the class is autoloadable'];
    }

    #[DataProvider('actionRules')]
    public function testSelectsActions(array $static, array $settings, array $expected): void
    {
        $class = new \ReflectionClass(ShopHelper::class);
        $defaults = array_map($class->getStaticPropertyValue(...), $names = array_combine(array_keys($static), array_keys($static)));
        array_map($class->setStaticPropertyValue(...), $names, $static);
        try {
            $container = self::container(['config' => [ShopHelper::class => $settings]]);
            $container->create(ShopHelper::class);
        } finally {
            array_map($class->setStaticPropertyValue(...), $names, $defaults);
        }
        $actions = array_keys($container->getActions());
        sort($actions);
        self::assertSame($expected, $actions);
        self::assertSame($expected ? [ShopHelper::class] : [], array_values(array_unique($container->getActions())));
    }

    public static function actionRules(): iterable
    {
        yield 'public methods, inherited ones included' => [[], [], ['addItem', 'payOrder', 'seeItem']];
        yield 'own methods only' => [['includeInheritedActions' => false], [], ['addItem', 'payOrder']];
        yield 'a list' => [['onlyActions' => ['seeItem']], [], ['seeItem']];
        yield 'a list reaches inherited methods' => [['includeInheritedActions' => false, 'onlyActions' => ['seeItem']], [], ['seeItem']];
        yield 'exclusions' => [['excludeActions' => ['payOrder', 'seeItem']], [], ['addItem']];
        yield 'aliases' => [['onlyActions' => ['addItem'], 'aliases' => ['buy' => 'addItem']], [], ['addItem', 'buy']];
        yield 'a part, no matter the case' => [[], ['part' => 'ITEMS'], ['addItem', 'seeItem']];
        yield 'several parts' => [[], ['part' => ['items', 'orders']], ['addItem', 'payOrder', 'seeItem']];
        yield 'all parts' => [[], ['part' => 'all'], ['addItem', 'payOrder', 'seeItem']];
        yield 'no part' => [[], ['part' => ''], ['addItem', 'payOrder', 'seeItem']];
        yield 'unknown part' => [[], ['part' => 'other'], []];
    }

    public function testCombinesSettingsOfTheModule(): void
    {
        $class = ConfiguredHelper::class;
        $create = static fn(array $modules) => self::container($modules)->create($class)->_getConfig();
        self::assertEquals(['url' => 'a', 'port' => 80], $create(['config' => [$class => ['url' => 'a']]]));
        self::assertEquals(['url' => 'a', 'port' => 81], $create(['enabled' => [['\\' . $class => ['url' => 'a', 'port' => 81]]]]));
        self::assertEquals(['url' => 'b', 'port' => 81], $create(['enabled' => [[$class => ['url' => 'a', 'port' => 81]]], 'config' => [$class => ['url' => 'b']]]));
    }

    public function testRequiresSettings(): void
    {
        $this->expectException(ModuleConfigException::class);
        $this->expectExceptionMessage('Options: url are required');
        self::container()->create(ConfiguredHelper::class);
    }

    public function testRestoresSettingsAfterATest(): void
    {
        $module = self::container(['config' => [ConfiguredHelper::class => ['url' => 'a']]])->create(ConfiguredHelper::class);
        $module->_reconfigure(['port' => 1]);
        $module->_reconfigure(['url' => 'b']);
        self::assertEquals(['url' => 'b', 'port' => 80], $module->_getConfig(), 'based on the original settings');
        self::assertSame(2, $module->reconfigured);
        $module->_resetConfig();
        self::assertEquals(['url' => 'a', 'port' => 80], $module->_getConfig());
    }

    public function testGivesHelpersTheContainer(): void
    {
        $container = self::container();
        self::assertSame($container, $container->create(AwareHelper::class)->container);
    }

    public function testGivesModulesTheOnesTheyDependOn(): void
    {
        $container = self::container(['config' => [NeedyHelper::class => ['depends' => [ConfiguredHelper::class, 'Asserts']]]]);
        $needy = $container->create(NeedyHelper::class);
        self::assertSame([$container->getModule(ConfiguredHelper::class), $container->getModule('Asserts')], $needy->given);
        self::assertSame([], $container->getActions(), "modules for the use of others have no actions, and needn't be configured");

        self::assertFalse($container->hasModule('\\' . NeedyHelper::class));

        $container->create('Asserts');
        self::assertSame($needy->given[1], $container->getModule('Asserts'));
        self::assertArrayHasKey('assertSame', $container->getActions(), 'it has been enabled later on');
    }

    public function testDependsOnASingleModule(): void
    {
        $needy = self::container(['enabled' => [[NeedsOneHelper::class => ['depends' => 'Asserts']]]])->create(NeedsOneHelper::class);
        self::assertInstanceOf(Asserts::class, $needy->given[0]);
    }

    #[DataProvider('incompleteDependencies')]
    public function testTellsWhichDependencyIsMissing(array $depends, string $message): void
    {
        $this->expectException(ModuleRequireException::class);
        $this->expectExceptionMessage($message);
        self::container(['config' => [NeedyHelper::class => ['depends' => $depends]]])->create(NeedyHelper::class);
    }

    public function testOptionalArgumentsDontMakeADependencyOptional(): void
    {
        $this->expectException(ModuleRequireException::class);
        $this->expectExceptionMessage('set the first');
        self::container()->create(NeedsOneHelper::class);
    }

    public function testDoesntValidateSettingsAgainAfterTheConstructor(): void
    {
        self::assertInstanceOf(LateRequirementsHelper::class, self::container()->create(LateRequirementsHelper::class));
    }

    public function testNeedsFieldsOfModulesThatWereDependenciesBefore(): void
    {
        $container = self::container();
        $container->create(ConfiguredHelper::class, active: false);
        $this->expectException(ModuleConfigException::class);
        $container->create(ConfiguredHelper::class);
    }

    public static function incompleteDependencies(): iterable
    {
        yield 'all' => [[], "This module depends on First\n\n \nset the first"];
        yield 'some' => [['Asserts'], "This module depends on Second\n\n \nset the second"];
    }

    public function testInjectsObjectsAndModulesIntoHelpers(): void
    {
        $container = self::container();
        $helper = $container->create(CuriousHelper::class);
        self::assertSame($container->getModule('Asserts'), $helper->asserts);
        self::assertInstanceOf(\ArrayObject::class, $helper->object);
        self::assertNull($helper->optional, 'optional modules have to be enabled');
        self::assertArrayNotHasKey('assertSame', $container->getActions());
    }

    #[DataProvider('conflicts')]
    public function testDetectsConflicts(string $class, array $settings, bool $isConflict): void
    {
        $container = self::container(['config' => [$class => $settings]]);
        $container->create($class);
        $container->create('Asserts');
        $isConflict && $this->expectException(ModuleConflictException::class);
        $container->validateConflicts();
        self::assertTrue($container->hasModule('Asserts'));
    }

    public static function conflicts(): iterable
    {
        yield 'with a module' => [RivalHelper::class, [], true];
        yield 'with a class' => [RivalOfClassHelper::class, [], true];
        yield 'none' => [ShopHelper::class, [], false];
        yield 'parts keep out of the way' => [PartedRivalHelper::class, ['part' => 'items'], false];
        yield 'several parts, too' => [PartedRivalHelper::class, ['part' => ['', 'items']], false];
        yield 'an empty part does not' => [PartedRivalHelper::class, ['part' => ''], true];
        yield 'all parts do not' => [PartedRivalHelper::class, ['part' => 'all'], true];
    }

    public function testInactiveModulesConflictWithNone(): void
    {
        $container = self::container();
        $container->create(RivalHelper::class);
        $container->create('Asserts', active: false);
        $container->validateConflicts();
        self::assertTrue($container->hasModule('Asserts'));
    }
}

class BaseHelper extends Module
{
    /** @part items */
    public function seeItem()
    {
    }
}

class ShopHelper extends BaseHelper implements PartedModule
{
    public static bool $includeInheritedActions = true;

    public static array $onlyActions = [];

    public static array $excludeActions = [];

    public static array $aliases = [];

    public function _parts(): array
    {
        return ['items', 'orders'];
    }

    /** @part Items */
    public function addItem()
    {
    }

    /**
     * @part orders
     */
    public function payOrder()
    {
    }

    public function _hidden()
    {
    }

    protected function helps()
    {
    }
}

class ConfiguredHelper extends Module
{
    public int $reconfigured = 0;

    protected array $config = ['port' => 80];

    protected array $requiredFields = ['url'];

    protected function onReconfigure()
    {
        $this->reconfigured++;
    }
}

class LateRequirementsHelper extends Module
{
    public function __construct(ModuleContainer $moduleContainer, ?array $config = null)
    {
        parent::__construct($moduleContainer, $config);
        $this->requiredFields = ['url'];
    }
}

class AwareHelper extends Module
{
    public ?ModuleContainer $container = null;

    public function _inject(ModuleContainer $container)
    {
        $this->container = $container;
    }
}

class NeedyHelper extends Module implements DependsOnModule
{
    public array $given = [];

    public function _depends(): array
    {
        return ['First' => 'set the first', 'Second' => 'set the second'];
    }

    public function _inject(Module $first, Module $second)
    {
        $this->given = [$first, $second];
    }
}

class NeedsOneHelper extends NeedyHelper
{
    public function _depends(): array
    {
        return ['First' => 'set the first'];
    }

    public function _inject(?Module $first = null, ?Module $second = null)
    {
        $this->given = [$first];
    }
}

class CuriousHelper extends Module
{
    public ?object $asserts = null;

    public ?object $object = null;

    public ?object $optional = null;

    public function _inject(Asserts $asserts, \ArrayObject $object, ?ShopHelper $optional = null, string ...$rest)
    {
        [$this->asserts, $this->object, $this->optional] = [$asserts, $object, $optional];
    }
}

class RivalHelper extends Module implements ConflictsWithModule
{
    public function _conflicts(): string
    {
        return 'Asserts';
    }
}

class RivalOfClassHelper extends RivalHelper
{
    public function _conflicts(): string
    {
        return '\Codeception\Module\Asserts';
    }
}

class PartedRivalHelper extends RivalHelper implements PartedModule
{
    public function _parts(): array
    {
        return ['items'];
    }
}

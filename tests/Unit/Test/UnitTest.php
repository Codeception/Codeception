<?php

declare(strict_types=1);

namespace Tests\Unit\Test;

use Codeception\Attribute\Depends;
use Codeception\Attribute\Group;
use Codeception\Exception\TestRuntimeException;
use Codeception\Scenario;
use Codeception\Test\Cept;
use Codeception\Test\Cest;
use Codeception\Test\Metadata;
use Codeception\Test\TestCaseWrapper;
use Codeception\Test\Unit;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\SkippedWithMessageException;
use Tests\Support\UnitTestCase;

final class UnitTest extends UnitTestCase
{
    public function testKnowsItself(): void
    {
        $test = new ExampleTest('testIt');
        $test->setMetadata($metadata = new Metadata());
        $metadata->setFilename('a.php');
        $metadata->setCurrent(['suite' => 'Unit']);
        self::assertSame(['a.php', 'testIt', 'Unit', $metadata], [$test->getFileName(), $test->getSignature(), $test->getCurrent('suite'), $test->getMetadata()]);
        self::assertSame(['name' => 'testIt', 'class' => ExampleTest::class, 'file' => 'a.php'], $test->getReportFields());
        $copy = clone $test;
        self::assertNotSame($metadata, $copy->getMetadata());
        self::assertNotSame($test->getScenario(), $copy->getScenario());
        self::assertInstanceOf(Scenario::class, $copy->getScenario());
    }

    #[TestWith(['testIt', ExampleTest::class . ':testIt'])]
    #[TestWith(['clone testIt', ExampleTest::class . ':testIt'])]
    #[TestWith(['!shallowClone testIt', ExampleTest::class . ':testIt'])]
    #[TestWith(['Other::testIt', 'Other:testIt'])]
    #[TestWith(['LoginCept', 'LoginCept'])]
    public function testResolvesDependencies(string $dependency, string $expected): void
    {
        self::assertSame($expected, TestCaseWrapper::dependencyName($dependency, ExampleTest::class));
    }

    public function testCollectsAttributes(): void
    {
        $test = new TestCaseWrapper(new ExampleTest('testMore'));
        self::assertSame(['all', 'more'], $test->getMetadata()->getGroups());
        self::assertSame([ExampleTest::class . ':testIt', 'Other:testA', 'Other:testB'], $test->fetchDependencies());
    }

    public function testAcceptsSingleValuesAsParameters(): void
    {
        $metadata = new Metadata();
        $metadata->setParams(['group' => 'shop']);
        self::assertSame(['shop'], $metadata->getGroups());
    }

    public function testGivesAccessToTheCode(): void
    {
        $test = new Cest($object = new ExampleCest(), 'works', __FILE__);
        self::assertSame([$object, 'works', 'works', 1, __FILE__], [$test->getTestInstance(), $test->getTestMethod(), $test->getName(), $test->count(), $test->getFileName()]);
        self::assertSame("    public function works(): void\n    {\n        // here\n    }\n", $test->getSourceCode());
        self::assertSame("<?php\n", new Cept('A', $this->write('ACept.php', "<?php\n"))->getSourceCode());
    }

    public function testMayBeSkippedByListeners(): void
    {
        $this->expectException(SkippedWithMessageException::class);
        new Cept('A', '')->markTestSkipped('later');
    }

    public function testIsNotExecutedByPhpunit(): void
    {
        $this->expectException(TestRuntimeException::class);
        new Cept('A', '')->run();
    }
}

#[Group('all')]
final class ExampleTest extends Unit
{
    #[Group('more')]
    #[Depends('testIt')]
    #[Depends('Other:testA', 'Other:testB')]
    public function testMore(): void
    {
    }

    public function testIt(): void
    {
    }
}

final class ExampleCest
{
    public function works(): void
    {
        // here
    }
}

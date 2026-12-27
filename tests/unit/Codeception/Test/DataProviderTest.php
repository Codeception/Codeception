<?php

declare(strict_types=1);

use Tests\Support\CodeTester;
use Codeception\Attribute\DataProvider as DataProviderAttribute;
use Codeception\Exception\InvalidTestException;
use Codeception\Lib\Notification;
use Codeception\Test\DataProvider;
use Codeception\Test\Unit;
use data\data_provider\DataProviderReceivesActorTest;
use data\data_provider\PublicEmptyDataProviderTest;

class DataProviderTest extends Unit
{
    protected CodeTester $tester;

    public function testParsesAnnotationContainingMethodNameOnly()
    {
        $result = DataProvider::parseDataProviderAnnotation('getData', 'UnitTest', 'testMethod');
        $this->assertSame(['UnitTest', 'getData'], $result);
    }

    public function testParsesAnnotationContainingClassNameAndMethodName()
    {
        $result = DataProvider::parseDataProviderAnnotation('AnotherClass::getData', 'UnitTest', 'testMethod');
        $this->assertSame(['AnotherClass', 'getData'], $result);
    }

    public function testParsesAnnotationContainingNamespacedClassNameAndMethodName()
    {
        $result = DataProvider::parseDataProviderAnnotation('Namespace\AnotherClass::getData', 'UnitTest', 'testMethod');
        $this->assertSame(['Namespace\AnotherClass', 'getData'], $result);
    }

    public function testParseAnnotationThrowsExceptionIfAnnotationContainsTooManyDoubleColons()
    {
        $this->expectException(InvalidTestException::class);
        $this->expectExceptionMessage('Data provider "AnotherClass::bug::getData" specified for UnitTest::testMethod is invalid');
        DataProvider::parseDataProviderAnnotation('AnotherClass::bug::getData', 'UnitTest', 'testMethod');
    }

    public function testReturnsNullIfMethodHasNoDataProvider()
    {
        $method = new ReflectionMethod($this, __FUNCTION__);
        $this->assertNull(DataProvider::getDataForMethod($method));
    }

    public function testExecutesPublicStaticDataProviderInTheSameClass()
    {
        require_once codecept_data_dir('data_provider/PublicStaticDataProviderTest.php');
        $method = new ReflectionMethod(PublicStaticDataProviderTest::class, 'testDataProvider');
        $result = DataProvider::getDataForMethod($method);

        $expectedResult = [
            'foo' => ['foo', 2],
            'bar' => ['bar', 3],
            'not baz' => ['baz', 5],
        ];

        $this->assertSame($expectedResult, $result);
    }

    public function testExecutesPublicDataProviderInTheSameClass()
    {
        require_once codecept_data_dir('data_provider/PublicDataProviderTest.php');
        $method = new ReflectionMethod(PublicDataProviderTest::class, 'testDataProvider');
        $result = DataProvider::getDataForMethod($method);

        $expectedResult = [
            'foo' => ['foo', 5],
            'bar' => ['bar', 6],
            'not baz' => ['baz', 7],
        ];

        $this->assertSame($expectedResult, $result);
    }

    public function testExecutesPublicEmptyDataProviderInTheSameClass()
    {
        require_once codecept_data_dir('data_provider/PublicEmptyDataProviderTest.php');
        $method = new ReflectionMethod(PublicEmptyDataProviderTest::class, 'testDataProvider');
        $result = DataProvider::getDataForMethod($method);

        $expectedResult = [];

        $this->assertSame($expectedResult, $result);
    }

    public function testExecutesPrivateDataProviderInTheSameClass()
    {
        require_once codecept_data_dir('data_provider/PrivateDataProviderTest.php');
        $method = new ReflectionMethod(PrivateDataProviderTest::class, 'testDataProvider');
        $result = DataProvider::getDataForMethod($method);

        $expectedResult = [
            ['foo', 5],
            ['bar', 6],
            ['baz', 7],
        ];

        $this->assertSame($expectedResult, $result);
    }

    public function testExecutesDataProviderSpecifiedUsingAttribute()
    {
        require_once codecept_data_dir('data_provider/AttributeDataProviderTest.php');
        $method = new ReflectionMethod(AttributeDataProviderTest::class, 'testDataProvider');
        $result = DataProvider::getDataForMethod($method);

        $expectedResult = [
            'foo' => ['foo', 5],
            'bar' => ['bar', 6],
            'not baz' => ['baz', 7],
        ];

        $this->assertSame($expectedResult, $result);
    }



    public function testExecutesPrivateDataProviderInAnotherClass()
    {
        require_once codecept_data_dir('data_provider/DataProviderInAnotherClassTest.php');
        $method = new ReflectionMethod(DataProviderInAnotherClassTest::class, 'testDataProvider');
        $result = DataProvider::getDataForMethod($method);

        $expectedResult = [
            'foo' => ['foo', 5],
            'bar' => ['bar', 6],
            'not baz' => ['baz', 7],
        ];

        $this->assertSame($expectedResult, $result);
    }

    public function testExecutesMultipleDataProviders()
    {
        require_once codecept_data_dir('data_provider/MultipleDataProviderTest.php');
        $method = new ReflectionMethod(MultipleDataProviderTest::class, 'testDataProvider');
        $result = DataProvider::getDataForMethod($method);

        $expectedResult = [
            'foo' => ['foo', 5],
            'bar' => ['bar', 6],
            'not baz' => ['baz', 7],
            'abc' => ['abc', 8],
            'def' => ['def', 9],
        ];

        $this->assertSame($expectedResult, $result);
    }

    public function testSupportsExampleAnnotations()
    {
        require_once codecept_data_dir('data_provider/ExampleAnnotationTest.php');
        $method = new ReflectionMethod(ExampleAnnotationTest::class, 'testExample');
        $result = DataProvider::getDataForMethod($method);

        $expectedResult = [
            ['foo', 5],
            ['bar', 6],
        ];

        $this->assertSame($expectedResult, $result);
    }

    public function testSupportsExamplesAttribute()
    {
        require_once codecept_data_dir('data_provider/ExamplesAttributeTest.php');
        $method = new ReflectionMethod(ExamplesAttributeTest::class, 'testExample');
        $result = DataProvider::getDataForMethod($method);

        $expectedResult = [
            ['foo', 7],
            ['bar', 8],
        ];

        $this->assertSame($expectedResult, $result);
    }

    public static function exampleRowAttributeProvider(): array
    {
        return [
            'single row'             => ['testSingleRow', [['foo', 7]]],
            'multiple rows'          => ['testMultipleRows', [['foo', null], ['bar', 8]]],
            'named arguments'        => ['testNamedArguments', [['name' => 'foo', 'value' => 7]]],
            'array values'           => ['testArrayValues', [[['a'], ['b']]]],
            'combined with examples' => ['testCombinedWithExamples', [['foo', 7], ['bar', 8], ['baz', 9]]],
        ];
    }

    #[DataProviderAttribute('exampleRowAttributeProvider')]
    public function testSupportsExampleRowAttribute(string $methodName, array $expectedResult)
    {
        require_once codecept_data_dir('data_provider/ExampleRowAttributeTest.php');
        $method = new ReflectionMethod(ExampleRowAttributeTest::class, $methodName);
        $result = DataProvider::getDataForMethod($method);

        $this->assertSame($expectedResult, $result);
    }

    public function testExamplesAttributeIsDeprecated()
    {
        require_once codecept_data_dir('data_provider/ExamplesAttributeTest.php');
        $method = new ReflectionMethod(ExamplesAttributeTest::class, 'testExample');
        $messages = new ReflectionProperty(Notification::class, 'messages');
        $before = $messages->getValue();

        DataProvider::getDataForMethod($method);

        $new = array_slice($messages->getValue(), count($before));
        $this->assertCount(1, $new);
        $this->assertStringContainsString('#[Examples] attribute is deprecated, use #[ExampleRow] instead', $new[0]);
        $this->assertStringContainsString('ExamplesAttributeTest.php:' . $method->getStartLine(), $new[0]);
    }

    public function testExampleRowAttributeIsNotDeprecated()
    {
        require_once codecept_data_dir('data_provider/ExampleRowAttributeTest.php');
        $method = new ReflectionMethod(ExampleRowAttributeTest::class, 'testSingleRow');
        $messages = new ReflectionProperty(Notification::class, 'messages');
        $before = $messages->getValue();

        DataProvider::getDataForMethod($method);

        $this->assertSame([], array_slice($messages->getValue(), count($before)));
    }

    public static function singleExamplesAttributeProvider(): array
    {
        return [
            'scalar values'         => ['testScalarValues', [['foo', 7]]],
            'null value'            => ['testNullValue', [['foo', null]]],
            'named arguments'       => ['testNamedArguments', [['name' => 'foo', 'value' => 7]]],
            'list of examples'      => ['testListOfExamples', [['foo', 7], ['bar', 8]]],
            'single array argument' => ['testSingleArrayArgument', [['foo', 7]]],
        ];
    }

    #[DataProviderAttribute('singleExamplesAttributeProvider')]
    public function testSupportsSingleExamplesAttribute(string $methodName, array $expectedResult)
    {
        require_once codecept_data_dir('data_provider/SingleExamplesAttributeTest.php');
        $method = new ReflectionMethod(SingleExamplesAttributeTest::class, $methodName);
        $result = DataProvider::getDataForMethod($method);

        $this->assertSame($expectedResult, $result);
    }

    public function testCombinesExampleAndDataProviderAnnotations()
    {
        require_once codecept_data_dir('data_provider/CombinedAnnotationDataProviderTest.php');
        $method = new ReflectionMethod(CombinedAnnotationDataProviderTest::class, 'testCombined');
        $result = DataProvider::getDataForMethod($method);

        $expectedResult = [
            ['foo1', 1],
            ['foo2', 2],
            'abc' => ['abc', 8],
            'def' => ['def', 9],
        ];

        $this->assertSame($expectedResult, $result);
    }

    public function testCombinesExampleAndDataProviderAttributes()
    {
        require_once codecept_data_dir('data_provider/CombinedAttributeDataProviderTest.php');
        $method = new ReflectionMethod(CombinedAttributeDataProviderTest::class, 'testCombined');
        $result = DataProvider::getDataForMethod($method);

        $expectedResult = [
            ['xyz1', 2],
            ['xyz2', 3],
            'foo' => ['foo', 5],
            'bar' => ['bar', 6],
            'not baz' => ['baz', 7],
        ];

        $this->assertSame($expectedResult, $result);
    }

    public function testExecutesPublicDataProviderInAnotherAbstractClass()
    {
        require_once codecept_data_dir('data_provider/AbstractDataProviderTest.php');
        $method = new ReflectionMethod(AbstractDataProviderTest::class, 'testDataProvider');
        $result = DataProvider::getDataForMethod($method, new ReflectionClass(AbstractDataProviderTest::class));

        $expectedResult = [
            'foo' => ['foo'],
        ];

        $this->assertSame($expectedResult, $result);
    }

    public function testExecutesDataProviderOverriddenInChildClass()
    {
        require_once codecept_data_dir('data_provider/OverriddenDataProviderTest.php');
        $method = new ReflectionMethod(OverriddenDataProviderTest::class, 'testOverriddenDataProvider');
        $result = DataProvider::getDataForMethod($method, new ReflectionClass(OverriddenDataProviderTest::class));

        $this->assertSame(['child' => ['child']], $result);
    }

    public function testExecutesPrivateDataProviderInheritedFromParentClass()
    {
        require_once codecept_data_dir('data_provider/OverriddenDataProviderTest.php');
        $method = new ReflectionMethod(OverriddenDataProviderTest::class, 'testInheritedDataProvider');
        $result = DataProvider::getDataForMethod($method, new ReflectionClass(OverriddenDataProviderTest::class));

        $this->assertSame(['parent' => ['parent']], $result);
    }

    public function testDataProviderReceivesActor()
    {
        require_once codecept_data_dir('data_provider/DataProviderReceivesActorTest.php');
        $method = new ReflectionMethod(DataProviderReceivesActorTest::class, 'testDataProvider');
        $result = DataProvider::getDataForMethod($method, I: $this->tester);

        $expectedResult = [
            'codeGuyMethod() exists'
        ];

        $this->assertSame($expectedResult, $result);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Test;

use Codeception\Test\Cept;
use Codeception\Test\Cest;
use Codeception\Test\Descriptor;
use Codeception\Test\Metadata;
use Codeception\Test\TestCaseWrapper;
use Codeception\Test\Unit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\SelfDescribing;
use Tests\Support\UnitTestCase;

final class DescriptorTest extends UnitTestCase
{
    private static function cest(int|string|null $index = null, ?array $example = null, ?string $env = null): Cest
    {
        $test = new Cest(new SignInCest(), 'signInWithURL', __FILE__);
        $test->getMetadata()->setIndex($index);
        $test->getMetadata()->setCurrent(array_filter(['example' => $example, 'env' => $env]));
        return $test;
    }

    public static function names(): iterable
    {
        $file = 'tests/Unit/Test/DescriptorTest.php';
        yield 'Cest' => [self::cest(), SignInCest::class . ':signInWithURL', "$file:signInWithURL", 'SignInCest: Sign in with url'];
        yield 'example' => [self::cest(1, ['a', '/b']), SignInCest::class . ':signInWithURL', "$file:signInWithURL#1", 'SignInCest: Sign in with url | "a","/b"'];
        yield 'named example' => [self::cest('admin', ['a']), SignInCest::class . ':signInWithURL', "$file:signInWithURL@admin", 'SignInCest: Sign in with url | "a"'];
        yield 'Cept' => [new Cept('SignIn', __FILE__), 'SignInCept', $file, 'SignInCept'];
        $cept = new Cept('SignIn', __FILE__);
        $cept->getMetadata()->setFeature('öffnen');
        yield 'Cept with a feature' => [$cept, 'SignInCept', $file, 'SignInCept: Öffnen'];
        $case = new SignInTest('testSignIn');
        yield 'test case with another name' => [new TestCaseWrapper(new SignInTest('testimonials')), SignInTest::class . ':testimonials', "$file:testimonials", 'SignInTest: Testimonials'];
        yield 'test case' => [new TestCaseWrapper($case), SignInTest::class . ':testSignIn', "$file:testSignIn", 'SignInTest: Sign in'];
        yield 'plain test case' => [new self('names'), self::class . ':names', "$file:names", self::class . '::names'];
        $case = new SignInTest('testSignIn');
        $case->setData(2, ['x']);
        yield 'data set' => [new TestCaseWrapper($case), SignInTest::class . ':testSignIn', "$file:testSignIn#2", 'SignInTest: Sign in | #2'];
    }

    #[DataProvider('names')]
    public function testNamesTests(SelfDescribing $test, string $signature, string $full, string $text): void
    {
        self::assertSame($signature, Descriptor::getTestSignature($test));
        self::assertSame($full, self::slashes(Descriptor::getTestFullName($test)));
        self::assertSame($text, Descriptor::getTestAsString($test));
        self::assertSame('tests/Unit/Test/DescriptorTest.php', self::slashes(Descriptor::getTestFileName($test)));
    }

    public function testNamesOtherThings(): void
    {
        $test = new class implements SelfDescribing {
            public function toString(): string
            {
                return 'something';
            }
        };
        self::assertSame('sign in with url', self::cest()->getSpecFromMethod());
        self::assertSame(['something', 'something', 'tests/Unit/Test/DescriptorTest.php'], [Descriptor::getTestSignature($test), Descriptor::getTestSignatureUnique($test), self::slashes(Descriptor::getTestFullName($test))]);
    }

    public function testUniqueSignaturesDiffer(): void
    {
        $examples = [['a'], ['b'], [\RoundingMode::HalfEven], [\RoundingMode::HalfOdd], ["\xff"], ["\xfe"], [new \ArrayObject()], [NAN], ['a' => 1]];
        $signatures = [
            Descriptor::getTestSignatureUnique(self::cest()),
            Descriptor::getTestSignatureUnique(self::cest(env: 'chrome')),
            ...array_map(static fn(array $example) => Descriptor::getTestSignatureUnique(self::cest(0, $example)), $examples),
        ];
        self::assertSame($signatures, array_values(array_unique($signatures)));
        self::assertSame(SignInCest::class . ':signInWithURL:chrome', $signatures[1]);
        self::assertSame($signatures[2], Descriptor::getTestSignatureUnique(self::cest(3, ['a'])), 'The order of examples should not matter');
    }

    #[TestWith([['string' => 'test value'], '5cf307a'])]
    #[TestWith([['enum' => \RoundingMode::HalfEven], '5df6988'])]
    #[TestWith([['enum' => \Dom\AdjacentPosition::BeforeBegin, 'list' => ['a', 'b' => \RoundingMode::HalfOdd]], '0e2e50b'])]
    public function testUniqueSignaturesStayTheSame(array $example, string $hash): void
    {
        self::assertSame(SignInCest::class . ":signInWithURL:$hash", Descriptor::getTestSignatureUnique(self::cest(0, $example)));
    }

    #[TestWith(['testSignIn', 'Sign in'])]
    #[TestWith(['test_sign_in', 'Sign in'])]
    #[TestWith(['signsIn', 'Signs in'])]
    #[TestWith(['testimonials', 'Testimonials'])]
    #[TestWith(['testÜberprüftÄmter', 'Überprüft ämter'])]
    #[TestWith(['überprüft', 'Überprüft'])]
    #[TestWith(["testCaf\xE9", 'Testcaf?'])]
    public function testTurnsNamesIntoWords(string $name, string $expected): void
    {
        self::assertSame($expected, Descriptor::getTestCaseNameAsString($name));
    }

    public function testShortensExamples(): void
    {
        $suffix = Descriptor::exampleSuffix(self::cest(0, [str_repeat('ä', 200), 1, true])->getMetadata());
        self::assertLessThan(90, mb_strlen($suffix));
        self::assertStringEndsWith(',1,true', $suffix);
    }

    public function testMetadata(): void
    {
        $metadata = new Metadata();
        self::assertSame([[], [], []], [$metadata->getParam('group'), $metadata->getParam('env'), $metadata->getParam('depends')]);
        self::assertSame([[], [], [], null, false], [$metadata->getGroups(), $metadata->getEnv(), $metadata->getDependencies(), $metadata->getSkip(), $metadata->isBlocked()]);
        $metadata->setParams(['Group' => ['a', 'b'], 'depends' => ['x'], 'custom' => [1]]);
        $metadata->setParams(['group' => ['b', 'c']]);
        $metadata->setGroups(['c', 'd']);
        self::assertSame(['a', 'b', 'c', 'd'], $metadata->getGroups());
        self::assertSame([['x'], [1], null], [$metadata->getDependencies(), $metadata->getParam('CUSTOM'), $metadata->getParam('other')]);
        $metadata->setSkip('later');
        self::assertSame(['later', true], [$metadata->getSkip(), $metadata->isBlocked()]);
        $metadata->addReport('png', 'a.png');
        self::assertSame([['png' => 'a.png'], []], [$metadata->getReports(), (clone $metadata)->getReports()]);
        $metadata->setServices(['di' => $this]);
        self::assertSame([$this, true, false], [$metadata->getService('di'), $metadata->hasService('di'), $metadata->hasService('other')]);
        $this->expectExceptionMessage('Service other is not defined');
        $metadata->getService('other');
    }
}

final class SignInCest
{
    public function signInWithURL(): void
    {
    }
}

final class SignInTest extends Unit
{
    public function testimonials(): void
    {
    }

    public function testSignIn(): void
    {
    }
}

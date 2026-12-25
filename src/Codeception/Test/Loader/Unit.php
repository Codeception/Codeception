<?php

declare(strict_types=1);

namespace Codeception\Test\Loader;

use Codeception\Exception\InvalidTestException;
use Codeception\Internal\Attributes;
use Codeception\Internal\PhpUnit;
use Codeception\Internal\TestCaseMethods;
use Codeception\Lib\Parser;
use Codeception\Test\DataProvider;
use Codeception\Test\TestCaseWrapper;
use PHPUnit\Framework\SkippedWithMessageException;
use PHPUnit\Framework\TestCase;

class Unit implements LoaderInterface
{
    private array $tests = [];

    public function getPattern(): string
    {
        return '~Test\.php$~';
    }

    public function loadTests(string $filename): void
    {
        Parser::load($filename);
        foreach (Parser::getClassesFromFile($filename) as $class) {
            if (!class_exists($class) || !new \ReflectionClass($class)->isInstantiable()) {
                continue;
            }
            if (!is_subclass_of($class, TestCase::class)) {
                if (str_ends_with($class, 'Test') && preg_grep('~^test~', get_class_methods($class))) {
                    throw new InvalidTestException("$class has to extend " . \Codeception\Test\Unit::class . ' or ' . TestCase::class);
                }
                continue;
            }
            $reflection = new \ReflectionClass($class);
            // throws if a constant is missing
            $defaults = $reflection->getDefaultProperties();
            foreach (TestCaseMethods::publicNamesOf($class) as $name) {
                $method = new \ReflectionMethod($class, $name);
                if (!self::isTest($method)) {
                    continue;
                }
                $params = Attributes::ofMethod($reflection, $method->name);
                $sets = isset($params['example']) || isset($params['dataprovider']) ? self::dataFor($method, $reflection) : null;
                if ($sets === [] && array_any($method->getAttributes(), self::skipsWhenEmpty(...))) {
                    $params['skip'] = ['The data provider returned nothing'];
                }
                // without data, a test that takes arguments fails
                array_push($this->tests, ...TestCaseWrapper::ofMethod($reflection, $method->name, $params, $sets ?: [null]));
            }
        }
    }

    private static function dataFor(\ReflectionMethod $method, \ReflectionClass $class): ?array
    {
        try {
            PhpUnit::skipUnlessRequirementsAreMet($class, $method);
        } catch (SkippedWithMessageException) {
            return null; // the test skips itself, but its data may not be available
        }
        return DataProvider::getDataForMethod($method, $class);
    }

    private static function skipsWhenEmpty(\ReflectionAttribute $attribute): bool
    {
        $provider = str_starts_with($attribute->getName(), \PHPUnit\Framework\Attributes\DataProvider::class) ? $attribute->newInstance() : null;
        return $provider && method_exists($provider, 'skipWhenEmpty') && $provider->skipWhenEmpty();
    }

    public static function isTest(\ReflectionMethod $method): bool
    {
        return $method->isPublic() && !$method->isStatic() && !$method->isAbstract() && (
            str_starts_with($method->name, 'test')
            || $method->getAttributes(\PHPUnit\Framework\Attributes\Test::class)
            || preg_match('~\*\h*@test\b~', (string) $method->getDocComment())
        );
    }

    public function getTests(): array
    {
        return $this->tests;
    }
}

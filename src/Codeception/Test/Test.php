<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Coverage\PhpCodeCoverageFactory;
use Codeception\Exception\TestRuntimeException;
use Codeception\Test\Interfaces\Descriptive;
use Codeception\Test\Interfaces\Reported;
use Codeception\TestInterface;
use PHPUnit\Framework\SkippedWithMessageException;
use PHPUnit\Metadata\Api\CodeCoverage;
use SebastianBergmann\CodeCoverage\Test\Target\TargetCollection;
use SebastianBergmann\CodeCoverage\Test\TestStatus;

abstract class Test implements TestInterface, Descriptive, Reported
{
    public const string STATUS_OK = 'ok';
    public const string STATUS_FAIL = 'fail';
    public const string STATUS_ERROR = 'error';

    protected ?Metadata $metadata = null;

    abstract public function test();

    public function getMetadata(): Metadata
    {
        return $this->metadata ??= new Metadata();
    }

    protected function setMetadata(Metadata $metadata): void
    {
        $this->metadata = $metadata;
    }

    public function getName(): string
    {
        return $this->getMetadata()->getName();
    }

    public function getFileName(): string
    {
        return $this->getMetadata()->getFilename();
    }

    public function getNumAssertions(): int
    {
        return \PHPUnit\Framework\Assert::getCount();
    }

    public function markTestSkipped(string $message = ''): never
    {
        throw new SkippedWithMessageException($message);
    }

    public function codeCoverageStart(): void
    {
        if ($this->getLinesToBeCovered() !== false) {
            PhpCodeCoverageFactory::build()->start(Descriptor::getTestSignatureUnique($this));
        }
    }

    public function codeCoverageEnd(string $status, float $time): void
    {
        if ($this->getLinesToBeCovered() !== false) {
            $name = $status === self::STATUS_OK ? 'success' : 'failure';
            PhpCodeCoverageFactory::build()->stop(
                true,
                // an enumeration since version 14 of the library
                enum_exists(TestStatus::class) ? TestStatus::from($name) : \SebastianBergmann\CodeCoverage\Test\TestStatus\TestStatus::$name(),
                TargetCollection::fromArray($this->getLinesToBeCovered()),
                TargetCollection::fromArray($this->getLinesToBeUsed()),
            );
        }
    }

    public function getLinesToBeCovered(): array|false
    {
        if ($this->getMetadata()->getParam('coversnothing') !== null) {
            return false;
        }
        [$class, $method] = $this->getImplementation();
        return $class === null ? [] : new CodeCoverage()->coversTargets($class, $method)->asArray();
    }

    public function getLinesToBeUsed(): array
    {
        [$class, $method] = $this->getImplementation();
        return $class === null ? [] : new CodeCoverage()->usesTargets($class, $method)->asArray();
    }

    /** @return array{class-string|null, string} */
    protected function getImplementation(): array
    {
        return [null, ''];
    }

    public function count(): int
    {
        return 1;
    }

    public function run(): void
    {
        throw new TestRuntimeException('Tests are executed by ' . \Codeception\Internal\TestRunner::class);
    }

    public function getReportFields(): array
    {
        $metadata = $this->getMetadata();
        return [
            'name' => $metadata->getName(),
            'class' => strtok($this->getSignature(), ':'),
            'file' => $this->getFileName(),
            'feature' => $metadata->getFeature() . Descriptor::exampleSuffix($metadata),
        ];
    }

    public function __clone()
    {
        $this->metadata = $this->metadata ? clone $this->metadata : null;
    }
}

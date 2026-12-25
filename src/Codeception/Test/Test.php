<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Coverage\PhpCodeCoverageFactory;
use Codeception\Exception\TestRuntimeException;
use Codeception\Test\Interfaces\Descriptive;
use Codeception\Test\Interfaces\Reported;
use Codeception\TestInterface;
use PHPUnit\Framework\Assert;
use PHPUnit\Metadata\Api\CodeCoverage;
use SebastianBergmann\CodeCoverage\Test\Target\TargetCollection;
use SebastianBergmann\CodeCoverage\Test\TestSize;
use SebastianBergmann\CodeCoverage\Test\TestSize\TestSize as LegacyTestSize;
use SebastianBergmann\CodeCoverage\Test\TestStatus;
use SebastianBergmann\CodeCoverage\Test\TestStatus\TestStatus as LegacyTestStatus;

abstract class Test implements TestInterface, Descriptive, Reported
{
    public const string STATUS_OK = 'ok';
    public const string STATUS_FAIL = 'fail';
    public const string STATUS_ERROR = 'error';

    protected ?Metadata $metadata = null;

    private int $additionalAssertions = 0;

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
        return Assert::getCount() + $this->additionalAssertions;
    }

    public function addToAssertionCount(int $count): void
    {
        $this->additionalAssertions += $count;
    }

    public function numberOfAssertionsPerformed(): int
    {
        return $this->getNumAssertions();
    }

    public function markTestSkipped(string $message = ''): never
    {
        Assert::markTestSkipped($message);
    }

    public function codeCoverageStart(): void
    {
        if ($this->getLinesToBeCovered() !== false) {
            $size = array_find(['large', 'medium', 'small'], fn(string $size) => in_array($size, $this->getMetadata()->getGroups(), true)) ?? 'unknown';
            PhpCodeCoverageFactory::build()->start(
                Descriptor::getTestSignatureUnique($this) ?: static::class,
                class_exists(LegacyTestSize::class) ? LegacyTestSize::$size() : TestSize::from($size),
            );
        }
    }

    public function codeCoverageEnd(string $status, float $time): void
    {
        $covered = $this->getLinesToBeCovered();
        if ($covered !== false) {
            $name = $status === self::STATUS_OK ? 'success' : 'failure';
            PhpCodeCoverageFactory::build()->stop(
                true,
                // an enumeration since php-code-coverage 14
                class_exists(LegacyTestStatus::class) ? LegacyTestStatus::$name() : TestStatus::from($name),
                TargetCollection::fromArray(array_values($covered)),
                TargetCollection::fromArray(array_values($this->getLinesToBeUsed())),
                $time,
            );
        }
    }

    public function getLinesToBeCovered(): array|false
    {
        if ($this->getMetadata()->getParam('coversnothing') !== null) {
            return false;
        }
        [$class, $method] = $this->getImplementation();
        return $class && $method ? new CodeCoverage()->coversTargets($class, $method)->asArray() : [];
    }

    public function getLinesToBeUsed(): array
    {
        [$class, $method] = $this->getImplementation();
        return $class && $method ? new CodeCoverage()->usesTargets($class, $method)->asArray() : [];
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
            'class' => explode(':', $this->getSignature())[0],
            'file' => $this->getFileName(),
            'feature' => $metadata->getFeature() . Descriptor::exampleSuffix($metadata),
        ];
    }

    public function __clone()
    {
        $this->metadata = $this->metadata ? clone $this->metadata : null;
    }
}

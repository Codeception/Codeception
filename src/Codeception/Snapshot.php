<?php

declare(strict_types=1);

namespace Codeception;

use Codeception\Exception\ContentNotFound;
use Codeception\Exception\Failure;
use Codeception\Internal\PhpUnit;
use Codeception\Util\Debug;

abstract class Snapshot
{
    use Util\Shared\Asserts;

    protected ?string $fileName = null;

    /** @var array|string|null */
    protected $dataSet;

    protected bool $showDiff = false;

    protected ?bool $refresh = null;

    protected bool $saveAsJson = true;

    protected string $extension = 'json';

    abstract protected function fetchData(): array|string|false;

    public function assert(): void
    {
        $data = $this->fetchData() ?: throw new ContentNotFound('Fetched snapshot is empty');
        $this->load();
        if (!$this->dataSet) {
            $this->dataSet = $data;
            $this->save();
            Debug::debug("Snapshot saved to {$this->getFileName()}");
            $this->assertFileExists($this->getFileName());
            return;
        }
        try {
            $this->compare($data);
        } catch (\Exception $failure) {
            PhpUnit::isFailedAssertion($failure) || throw $failure;
            Debug::debug('Snapshot assertion failed');
            if ($this->refresh ?? Debug::confirm('Should we update snapshot with fresh data? (Y/n)')) {
                $this->dataSet = $data;
                $this->save();
                Debug::debug('Snapshot data updated');
                return;
            }
            throw $this->showDiff ? $failure : new Failure($failure->getMessage(), 0, $failure);
        }
    }

    private function compare(array|string $data): void
    {
        try {
            $this->assertData($data);
        } catch (\Exception $failure) {
            PhpUnit::isFailedAssertion($failure) || throw $failure;
            $saved = $this->saveAsJson ? self::asArrays($data) : $data;
            $saved === $data ? throw $failure : $this->assertData($saved);
        }
    }

    /** Other objects may hold more than what is saved. */
    private static function asArrays(mixed $data): mixed
    {
        $data = $data instanceof \stdClass ? (array) $data : $data;
        return is_array($data) ? array_map(self::asArrays(...), $data) : $data;
    }

    protected function load(): void
    {
        $file = $this->getFileName();
        if (is_file($file)) {
            $content = (string) file_get_contents($file);
            $this->dataSet = $this->saveAsJson ? json_decode($content, true, flags: JSON_THROW_ON_ERROR) : $content;
            $this->dataSet || throw new ContentNotFound('Loaded snapshot is empty');
        }
    }

    protected function save(): void
    {
        $file = $this->getFileName();
        is_dir(dirname($file)) || mkdir(dirname($file), 0o777, true);
        file_put_contents($file, $this->saveAsJson ? json_encode($this->dataSet, JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : $this->dataSet);
    }

    protected function assertData(array|string $data): void
    {
        $this->assertSame($this->dataSet, $data, "Snapshot doesn't match real data");
    }

    public function shouldRefreshSnapshot(bool $refresh = true): void
    {
        $this->refresh = $refresh;
    }

    public function shouldShowDiffOnFail(bool $showDiff = true): void
    {
        $this->showDiff = $showDiff;
    }

    public function shouldSaveAsJson(bool $saveAsJson = true): void
    {
        $this->saveAsJson = $saveAsJson;
    }

    public function setSnapshotFileExtension(string $fileExtension = 'json'): void
    {
        $this->extension = $fileExtension;
    }

    protected function getFileName(): string
    {
        return codecept_data_dir($this->fileName ?? str_replace('\\', '.', static::class) . ".$this->extension");
    }
}

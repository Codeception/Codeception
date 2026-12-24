<?php

declare(strict_types=1);

namespace Codeception\Test;

use Codeception\Lib\Parser;

class Cept extends ScenarioTest
{
    public function __construct(string $name, string $file)
    {
        $this->getMetadata()->setName($name);
        $this->getMetadata()->setFilename($file);
    }

    public function preload(): void
    {
        $code = $this->getSourceCode();
        $parser = new Parser($this->getScenario(), $this->getMetadata());
        $parser->parseScenarioOptions($code);
        $parser->parseFeature($code);
    }

    public function test(): void
    {
        $this->createActor();
        $scenario = $this->getScenario();
        (function () use ($scenario): void {
            require $this->getFileName();
        })();
    }

    public function getSourceCode(): string
    {
        return file_get_contents($this->getFileName());
    }

    public function getSignature(): string
    {
        return $this->getMetadata()->getName() . 'Cept';
    }

    public function getReportFields(): array
    {
        return array_diff_key(parent::getReportFields(), ['class' => 1]);
    }

    public function toString(): string
    {
        $feature = $this->getMetadata()->getFeature();
        return $this->getSignature() . ($feature === '' ? '' : ': ' . ucfirst($feature));
    }
}

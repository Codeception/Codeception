<?php

declare(strict_types=1);

namespace Codeception\Lib\Interfaces;

interface DataMapper extends ORM, DoctrineProvider
{
    public function haveInRepository(string $entity, array $data);
}

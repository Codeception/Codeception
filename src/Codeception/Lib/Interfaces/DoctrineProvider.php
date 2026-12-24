<?php

declare(strict_types=1);

namespace Codeception\Lib\Interfaces;

interface DoctrineProvider
{
    public function _getEntityManager(): \Doctrine\ORM\EntityManagerInterface;
}

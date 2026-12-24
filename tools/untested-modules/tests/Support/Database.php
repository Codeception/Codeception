<?php

declare(strict_types=1);

namespace Tests\Support;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;

final class Database
{
    private static ?EntityManager $manager = null;

    public static function entityManager(): EntityManager
    {
        return self::$manager ??= self::create();
    }

    private static function create(): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__], true);
        $configuration->enableNativeLazyObjects(true);
        $file = codecept_output_dir('test.db');
        is_file($file) && unlink($file);
        $manager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $file]), $configuration);
        new SchemaTool($manager)->createSchema([$manager->getClassMetadata(User::class)]);
        return $manager;
    }
}

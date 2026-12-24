<?php

declare(strict_types=1);

use League\FactoryMuffin\Faker\Facade as Faker;
use Tests\Support\User;

$fm->define(User::class)->setDefinitions(['email' => Faker::email()]);

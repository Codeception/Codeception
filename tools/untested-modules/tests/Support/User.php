<?php

declare(strict_types=1);

namespace Tests\Support;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class User
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\Column]
    public string $email = '';

    #[ORM\Column]
    public bool $active = false;
}

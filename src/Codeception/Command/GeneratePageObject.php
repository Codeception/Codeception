<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Internal\Generator;

/**
 * Generates PageObject. Can be generated either globally, or just for one suite.
 * If PageObject is generated globally it will act as UIMap, without any logic in it.
 *
 * * `codecept g:page Login`
 * * `codecept g:page Registration`
 * * `codecept g:page Acceptance Login`
 */
class GeneratePageObject extends Generator
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED, 'page' => self::OPTIONAL];

    protected function generate(string $suite, ?string $name): void
    {
        [$suite, $name] = $name === null ? [null, $suite] : [$suite, $name];
        [$file, $namespace, $class] = $this->supportTarget('Page', $name, $suite);
        $constructor = $this->actorConstructor($suite);
        $this->write($file, <<<PHP
            <?php

            declare(strict_types=1);
            $namespace
            class $class
            {
                public static string \$URL = '';

                // Locators of the page and its forms, e.g. public string \$usernameField = '#username';
            $constructor}

            PHP, 'PageObject');
    }
}

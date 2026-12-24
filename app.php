<?php

declare(strict_types=1);

$installed = getcwd() . '/vendor/codeception/codeception/app.php';
if (!in_array('--no-redirect', $_SERVER['argv'], true) && is_file($installed) && realpath($installed) !== __FILE__) {
    fwrite(STDERR, "Using the version installed in vendor, add --no-redirect to avoid it\n");
    // the executable of a global installation has already named another autoloader
    $GLOBALS['_composer_autoload_path'] = getcwd() . '/vendor/autoload.php';
    require $installed;
    return;
}
$_SERVER['argv'] = array_values(array_diff($_SERVER['argv'], ['--no-redirect']));

require_once $GLOBALS['_composer_autoload_path'] ?? __DIR__ . '/autoload.php';

(new Codeception\Application())->run(); // the parentheses let earlier versions of PHP tell what is wrong

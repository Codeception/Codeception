<?php

declare(strict_types=1);

$installed = getcwd() . '/vendor/codeception/codeception/app.php';
if (!in_array('--no-redirect', $_SERVER['argv'], true) && is_file($installed) && realpath($installed) !== __FILE__) {
    fwrite(STDERR, "Using the version installed in vendor, add --no-redirect to avoid it\n");
    require $installed;
    return;
}
$_SERVER['argv'] = array_values(array_diff($_SERVER['argv'], ['--no-redirect']));

foreach ([$GLOBALS['_composer_autoload_path'] ?? null, __DIR__ . '/vendor/autoload.php', __DIR__ . '/../../autoload.php'] as $autoload) {
    if ($autoload && is_file($autoload)) {
        require_once $autoload;
        break;
    }
}

(new Codeception\Application())->run(); // the parentheses let earlier versions of PHP tell what is wrong

<?php

declare(strict_types=1);

set_error_handler(
    static function (int $severity, string $message, string $file, int $line): bool {
        if ((error_reporting() & $severity) === 0) {
            return false;
        }
        throw new ErrorException($message, 0, $severity, $file, $line);
    },
    E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE
);

require __DIR__ . '/../../autoload.php';

$codecept = new \Codeception\Codecept();
$codecept->run('dummy', 'FileExistsCept.php');

$result = $codecept->getResultAggregator();
echo 'Tests: ' . $result->testCount() . ($result->wasSuccessful() ? ', successful' : '') . "\n";

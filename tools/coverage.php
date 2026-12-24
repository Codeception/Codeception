<?php

declare(strict_types=1);

/*
 * Line coverage of a command and of all PHP processes it starts, which code coverage of a test runner can't see.
 *
 *     php tools/coverage.php [--save=file] [--compare=file] <command>
 *
 * `--save` keeps the executed lines, `--compare` lists the lines that an earlier run executed and this one didn't.
 * Needs pcov. The processes load this file through `auto_prepend_file`.
 */

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\PcovDriver;
use SebastianBergmann\CodeCoverage\Filter;

if ($directory = getenv('COVERAGE_OF_PROCESSES')) {
    \pcov\start();
    // twice, to run after the shutdown functions of the measured code
    register_shutdown_function(static function () use ($directory): void {
        register_shutdown_function(static function () use ($directory): void {
            \pcov\stop();
            file_put_contents("$directory/" . uniqid((string) getmypid(), true), serialize(\pcov\collect()));
        });
    });
    unset($directory);
    return;
}

require __DIR__ . '/../vendor/autoload.php';

['save' => $save, 'compare' => $compare] = getopt('', ['save:', 'compare:'], $rest) + ['save' => '', 'compare' => ''];
$command = implode(' ', array_map(escapeshellarg(...), array_slice($argv, $rest)));
($command !== '' && is_string($save) && is_string($compare)) || exit("Usage: php tools/coverage.php [--save=file] [--compare=file] <command>\n");
$before = $compare === '' ? null : json_decode(@file_get_contents($compare) ?: exit("Can't read $compare\n"), true, flags: JSON_THROW_ON_ERROR);
$root = dirname(__DIR__);

$directory = sys_get_temp_dir() . '/coverage-' . getmypid();
(mkdir($directory, 0o700) && mkdir("$directory/php.d")) || exit("Can't create $directory\n");
file_put_contents("$directory/php.d/coverage.ini", 'auto_prepend_file=' . __FILE__ . "\npcov.enabled=1\npcov.directory=$root\npcov.exclude=\"~/vendor/(?!codeception/codeception/)~\"\n");
passthru('COVERAGE_OF_PROCESSES=' . escapeshellarg($directory) . ' PHP_INI_SCAN_DIR=' . escapeshellarg(getenv('PHP_INI_SCAN_DIR') . ":$directory/php.d") . " $command", $exitCode);

$executed = [];
foreach (glob("$directory/*") ?: [] as $file) {
    foreach (is_file($file) && ($content = file_get_contents($file)) ? unserialize($content) : [] as $source => $lines) {
        foreach ($lines as $line => $count) {
            $executed[$source][$line] = max($executed[$source][$line] ?? -1, min($count, 1));
        }
    }
    is_file($file) && unlink($file);
}
unlink("$directory/php.d/coverage.ini");
rmdir("$directory/php.d");
rmdir($directory);

$filter = new Filter();
foreach (['src', 'ext'] as $sources) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$sources", FilesystemIterator::SKIP_DOTS)) as $file) {
        $file->getExtension() === 'php' && $filter->includeFile($file->getPathname());
    }
}
$executed = array_intersect_key($executed, array_flip($filter->files()));
$coverage = new CodeCoverage(new PcovDriver($filter), $filter);
$coverage->append(RawCodeCoverageData::fromLineCoverage($executed), 'all');
$data = $coverage->getData()->lineCoverage();

$relative = static fn(string $path) => substr($path, strlen($root) + 1);
$covered = $total = $open = [];
foreach ($data as $path => $lines) {
    $lines = array_filter($lines, is_array(...));
    $total[$relative($path)] = count($lines);
    $covered[$relative($path)] = array_keys(array_filter($lines));
    $open[$relative($path)] = array_diff(array_keys($lines), $covered[$relative($path)]);
}
asort($total);
echo "\nLine coverage, all processes\n";
foreach ($total as $path => $count) {
    $open[$path] && printf("%6.1f%%  %4d missing  %s: %s\n", 100 * count($covered[$path]) / $count, count($open[$path]), $path, implode(' ', $open[$path]));
}
printf("%6.2f%%  %d of %d lines\n", 100 * array_sum(array_map(count(...), $covered)) / array_sum($total), array_sum(array_map(count(...), $covered)), array_sum($total));

$save === '' || file_put_contents($save, json_encode($covered));
if ($before !== null) {
    $lost = '';
    foreach ($before as $path => $lines) {
        $missing = array_diff($lines, $covered[$path] ?? []);
        $lost .= $missing ? "$path: " . implode(' ', $missing) . "\n" : '';
    }
    echo "\nExecuted before, not now\n", $lost ?: "none\n";
}
exit($exitCode);

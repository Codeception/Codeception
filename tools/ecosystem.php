#!/usr/bin/env php
<?php

/**
 * Black-box acceptance harness: runs the untouched test suites of the Codeception ecosystem.
 *
 *   tools/ecosystem.php install [name...]   create workspaces and install their dependencies
 *   tools/ecosystem.php run [name...]       run the suites and print a scoreboard
 *   tools/ecosystem.php list                print the manifest, including what is excluded and why
 *
 * ECOSYSTEM_SRC  directory holding the clones of github.com/Codeception/* (default: ../codeception)
 * ECOSYSTEM_WORK directory for the workspaces and logs (default: ../ecosystem)
 * JOBS           number of targets that run at once (default: 4)
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$src  = getenv('ECOSYSTEM_SRC') ?: dirname($root) . '/codeception';
$work = getenv('ECOSYSTEM_WORK') ?: dirname($root) . '/ecosystem';
['targets' => $targets, 'excluded' => $excluded] = require __DIR__ . '/ecosystem.manifest.php';

$command = $argv[1] ?? 'list';
$names = array_slice($argv, 2);
$selected = $names ? array_intersect_key($targets, array_flip($names)) : $targets;
if ($unknown = array_diff($names, array_keys($targets))) {
    fwrite(STDERR, 'Unknown target: ' . implode(', ', $unknown) . "\n");
    exit(2);
}
is_dir("$work/.logs") || mkdir("$work/.logs", 0o777, true);

exit(match ($command) {
    'install' => install($selected, $src, $work, $root),
    'run' => run($selected, $work),
    'list' => listTargets($targets, $excluded),
    default => throw new InvalidArgumentException("Unknown command $command"),
});

function install(array $targets, string $src, string $work, string $root): int
{
    foreach ($targets as $name => &$target) {
        $dir = "$work/$name";
        $origin = $target['source'] ?? "$src/$name";
        if (isset($target['branch'])) {
            $clone = "$origin-$target[branch]";
            is_dir($clone) || passthru("git clone -q --depth 1 -b $target[branch] https://github.com/Codeception/$name $clone");
            $origin = $clone;
        }
        shell_exec("mkdir -p $dir && rsync -a --delete --exclude=/vendor --exclude=/node_modules --exclude=/composer.lock --exclude=/.git $origin/ $dir/");
        is_file("$dir/composer.json") && wire("$dir/composer.json", $root, $src, $target);
        $target['commands'] = $target['install'] ?? ['composer update -n --no-progress'];
    }
    return pool($targets, $work, '.install', ending(...));
}

function ending(string $log): string
{
    $ending = substr($log, -160);
    return trim(preg_replace('~\s+~', ' ', $ending) ?? $ending);
}

function readJson(string $file): array
{
    return json_decode(file_get_contents($file) ?: throw new RuntimeException("Can't read $file"), true, flags: JSON_THROW_ON_ERROR);
}

function wire(string $file, string $root, string $src, array $target): void
{
    $json = readJson($file);
    $irrelevant = '~phpstan|psalm|php_codesniffer|php-cs-fixer|coding-standard|phplint|easy-coding-standard|rector|security-advisories|phpmd|pdepend|^ext-~';
    foreach (['require', 'require-dev'] as $section) {
        $json[$section] = array_filter(
            $json[$section] ?? [],
            static fn(string $package) => $package !== 'codeception/codeception' && !preg_match($irrelevant, $package),
            ARRAY_FILTER_USE_KEY,
        );
    }
    $modules = $target['modules'] ?? [];
    $target['require'] = ($target['require'] ?? []) + array_fill_keys(array_map(static fn(string $module) => readJson("$src/$module/composer.json")['name'], $modules), '*@dev');
    $core = ($target['core'] ?? true) ? ['codeception/codeception' => '6.0.x-dev as 5.4.0'] : [];
    $json['require-dev'] = $core + $target['require'] + $json['require-dev'] ?: new stdClass();
    $json['require'] = array_diff_key($json['require'], $target['require']) ?: new stdClass();
    $json['repositories'] = [
        ['type' => 'path', 'url' => $root, 'options' => ['versions' => ['codeception/codeception' => '6.0.x-dev']]],
        ...array_map(static fn(string $module) => ['type' => 'path', 'url' => "$src/$module", 'options' => ['symlink' => false]], $modules),
        ...array_values($json['repositories'] ?? []),
    ];
    // without a version Composer assumes 1.0.0, which our `conflict` rules refuse
    $json['version'] = '99.x-dev';
    $json['minimum-stability'] = 'dev';
    $json['prefer-stable'] = true;
    unset($json['config']['platform']);
    $json['config']['allow-plugins'] = true;
    $json['config']['policy'] = ['advisories' => ['block' => false]];
    file_put_contents($file, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function run(array $targets, string $work): int
{
    $refresh = 'composer dump-autoload -q --no-scripts';
    $targets = array_map(static fn(array $target) => ['commands' => [...$target['core'] ?? true ? [$refresh] : [], ...(array) $target['run']]] + $target, $targets);

    return pool($targets, $work, '', static function (string $log): string {
        $log = preg_replace('~\e\[[\d;]*m~', '', $log) ?? $log;
        return preg_match_all('~^.*(?:Tests: \d|OK \().*$~m', $log, $match)
            ? implode(' | ', array_map(trim(...), $match[0]))
            : throw new UnexpectedValueException('No tests: ' . ending($log));
    });
}

/** @param callable(string): string $summarize */
function pool(array $queue, string $work, string $suffix, callable $summarize): int
{
    $jobs = (int) (getenv('JOBS') ?: 4);
    $running = $failed = [];
    $total = count($queue);
    while ($queue || $running) {
        foreach ($queue as $name => $target) {
            $lock = $target['lock'] ?? $name;
            if (count($running) >= $jobs || in_array($lock, array_column($running, 'lock'), true)) {
                continue;
            }
            unset($queue[$name]);
            $log = "$work/.logs/$name$suffix.log";
            $process = proc_open(
                ['bash', '-c', implode(' && ', $target['commands'])],
                [['file', '/dev/null', 'r'], ['file', $log, 'w'], ['file', $log, 'a']],
                $pipes,
                "$work/$name",
                ($target['env'] ?? []) + ['COMPOSER_ALLOW_SUPERUSER' => '1'] + getenv(),
            ) ?: throw new RuntimeException("Can't start $name");
            $running[$name] = ['lock' => $lock, 'log' => $log, 'start' => microtime(true), 'process' => $process, 'without' => $target['without'] ?? null];
        }
        usleep(20_000);
        foreach ($running as $name => $job) {
            $status = proc_get_status($job['process']);
            if ($status['running']) {
                continue;
            }
            unset($running[$name]);
            $isGreen = $status['exitcode'] === 0;
            try {
                $output = file_get_contents($job['log']);
                $output !== false || throw new UnexpectedValueException("Can't read $job[log]");
                $summary = $summarize($output);
            } catch (UnexpectedValueException $e) {
                [$isGreen, $summary] = [false, $e->getMessage()];
            }
            $isGreen || $failed[] = $name;
            $without = isset($job['without']) && $suffix === '' ? "\n     without $job[without]" : '';
            printf(
                "%s %-22s %6.2fs  %s$without\n",
                $isGreen ? 'PASS' : 'FAIL',
                $name,
                microtime(true) - $job['start'],
                $summary,
            );
        }
    }
    printf("\n%d/%d green%s\n", $total - count($failed), $total, $failed ? ', failed: ' . implode(' ', $failed) : '');
    return $failed ? 1 : 0;
}

function listTargets(array $targets, array $excluded): int
{
    foreach ($targets as $name => $target) {
        printf("%-26s %s\n", $name, implode(' && ', (array) $target['run']));
        isset($target['without']) && printf("%-26s without %s\n", '', $target['without']);
    }
    echo "\nExcluded:\n";
    foreach ($excluded as $name => $why) {
        printf("%-26s %s\n", $name, $why);
    }
    return 0;
}

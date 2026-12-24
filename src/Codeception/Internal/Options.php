<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Exception\ConfigurationException;
use Codeception\Internal\Config\Merge;
use Codeception\Lib\Console\Output;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final readonly class Options
{
    private const array REPORTS = [
        'xml' => 'report.xml',
        'phpunit-xml' => 'phpunit-report.xml',
        'html' => 'report.html',
        'coverage' => 'coverage.serialized',
        'coverage-html' => 'coverage',
        'coverage-xml' => 'coverage.xml',
        'coverage-text' => 'coverage.txt',
        'coverage-phpunit' => 'coverage-phpunit',
        'coverage-cobertura' => 'cobertura.xml',
        'coverage-crap4j' => 'crap4j.xml',
    ];

    /**
     * @param string[] $environments
     * @param string[] $groups
     * @param string[] $skipGroups
     * @param string[] $skipSuites
     * @param string[] $extensions
     * @param array{int, int}|null $shard
     * @param array<string, string|null> $reports
     * @param array<string, mixed> $input
     */
    public function __construct(
        public string $target = '',
        public string $test = '',
        public ?string $config = null,
        public array $overrides = [],
        public array $environments = [],
        public array $groups = [],
        public array $skipGroups = [],
        public array $skipSuites = [],
        public array $extensions = [],
        public ?Filter $filter = null,
        public ?array $shard = null,
        public int $seed = 0,
        public int $failFast = 0,
        public bool $noRebuild = false,
        public bool $compact = false,
        public bool $steps = false,
        public bool $silent = false,
        public bool $noArtifacts = false,
        public ?string $bootstrap = null,
        public array $reports = [],
        private array $input = [],
    ) {
    }

    public static function fromInput(InputInterface $input): self
    {
        $reports = [];
        foreach (self::REPORTS as $type => $file) {
            if ($input->getOption($type) !== false) {
                $reports[$type] = $input->getOption($type) ?? $file;
            }
        }
        if (array_any(array_keys($reports), static fn(string $type) => str_starts_with($type, 'coverage'))) {
            $reports['coverage'] = $input->getOption('disable-coverage-php') ? null : $reports['coverage'] ?? self::REPORTS['coverage'];
        }
        $shard = $input->getOption('shard');
        if ($shard !== null && (!preg_match('~^(\d+)/(\d+)$~', $shard, $match) || $match[1] < 1 || $match[1] > $match[2])) {
            throw new ConfigurationException("Shard must be given as N/TOTAL, e.g. 1/3, got $shard");
        }
        $filter = (string) ($input->getOption('filter') ?? $input->getOption('grep'));
        $failFast = $input->getOption('fail-fast');
        if (is_string($failFast) && (!ctype_digit($failFast) || (int) $failFast === 0)) {
            throw new ConfigurationException("--fail-fast takes the number of failures to stop after, got $failFast");
        }
        $names = static fn(string $option) => array_merge(...array_map(static fn(string $names) => explode(',', $names), $input->getOption($option)));
        return new self(
            target: (string) $input->getArgument('suite'),
            test: (string) $input->getArgument('test'),
            config: $input->getOption('config'),
            overrides: self::overrides($input->getOption('override')),
            environments: preg_replace('~\s*,\s*~', ',', $input->getOption('env')),
            groups: $names('group'),
            skipGroups: $names('skip-group'),
            skipSuites: $input->getOption('skip'),
            extensions: $input->getOption('ext'),
            filter: $filter === '' ? null : new Filter($filter),
            shard: $shard === null ? null : [(int) $match[1], (int) $match[2]],
            seed: (int) ($input->getOption('seed') ?? random_int(1, mt_getrandmax())),
            failFast: $failFast === false ? 0 : (int) ($failFast ?? 1),
            noRebuild: $input->getOption('no-rebuild'),
            compact: $input->getOption('report'),
            steps: $input->getOption('steps'),
            silent: $input->getOption('silent'),
            noArtifacts: $input->getOption('no-artifacts'),
            bootstrap: $input->getOption('bootstrap') ?: null,
            reports: $reports,
            input: $input->getOptions(),
        );
    }

    public function withFilter(?string $filter): self
    {
        if ($filter === null || $filter === '') {
            return $this;
        }
        $this->filter && throw new ConfigurationException("--filter can't be used together with the name of a test");
        $values = get_object_vars($this);
        return new self(...['filter' => new Filter($filter, isMethod: true)] + $values);
    }

    public function toArray(array $settings): array
    {
        // extensions check these two with isset()
        $input = array_diff_key($this->input, array_filter(['no-ansi' => !($this->input['no-ansi'] ?? false), 'no-interaction' => !($this->input['no-interaction'] ?? false)]));
        return [
            'groups' => $this->groups ?: null,
            'excludeGroups' => $this->skipGroups ?: null,
            'env' => $this->environments ?: null,
            'filter' => $this->filter ? $this->input['filter'] ?? $this->input['grep'] ?? null : null,
            'fail-fast' => $this->failFast,
            'seed' => $this->seed,
            'report' => $this->compact,
            'silent' => $this->silent || ($settings['silent'] ?? false),
            'debug' => $settings['verbosity'] >= Output::VERBOSITY_VERY_VERBOSE,
            'interactive' => !($this->input['no-interaction'] ?? false),
            'ansi' => !($this->input['no-ansi'] ?? false),
        ] + array_diff_key($this->reports, ['coverage' => 1]) + ['coverage' => array_key_exists('coverage', $this->reports)] + $settings + $input;
    }

    public static function overrides(array $values): array
    {
        $config = [];
        foreach ($values as $value) {
            $keys = explode(': ', $value);
            count($keys) > 1 || throw new ConfigurationException("--override should have config passed as \"key: value\", got: $value");
            $leaf = array_pop($keys);
            $yaml = implode('', array_map(static fn(int $depth, string $key) => str_repeat('  ', $depth) . trim($key) . ":\n", array_keys($keys), $keys));
            try {
                $override = Yaml::parse(rtrim($yaml, "\n") . " $leaf", Yaml::PARSE_CONSTANT);
            } catch (ParseException $e) {
                throw new ConfigurationException("Invalid option --override \"$value\": {$e->getMessage()}", previous: $e);
            }
            $config = Merge::deep($config, $override);
        }
        return $config;
    }
}

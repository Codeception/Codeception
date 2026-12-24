<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Codeception\Configuration;
use Codeception\Coverage\Subscriber\LocalServer;
use Codeception\Exception\ModuleException;
use Codeception\Lib\Interfaces\Remote;
use Codeception\Lib\Interfaces\Web;
use Codeception\Lib\ModuleContainer;
use Codeception\Module;
use Codeception\Module\WebDriver;
use Codeception\Test\Descriptor;
use Codeception\TestInterface;
use Codeception\Util\FileSystem;
use SebastianBergmann\CodeCoverage\CodeCoverage;

final class RemoteCoverage extends Module
{
    /** Servers may answer before they have finished writing. */
    private const int SECONDS_TO_WAIT = 5;

    private const array REMOTE_REPORTS = [
        'coverage-xml' => ['clover', '.remote.coverage.xml'],
        'coverage-html' => ['html', '.remote.coverage'],
        'coverage-crap4j' => ['crap4j', '.remote.crap4j.xml'],
        'coverage-cobertura' => ['cobertura', '.remote.cobertura.xml'],
        'coverage-phpunit' => ['phpunit', '.remote.coverage-phpunit'],
    ];

    private static ?self $active = null;

    private bool $isCleared = false;

    /** @var array<string, string> */
    private array $cookie = [];

    public function __construct(ModuleContainer $container, private readonly Module&Remote&Web $browser, private readonly array $settings, private readonly Coverage $coverage)
    {
        parent::__construct($container);
    }

    public static function create(ModuleContainer $container, array $settings, ?Coverage $coverage): ?self
    {
        $browser = array_find($container->all(), static fn(Module $module) => $module instanceof Remote);
        if (!$coverage || !$browser || !($settings['coverage']['enabled'] ?? false)) {
            return null;
        }
        $browser instanceof Web || throw new ModuleException($browser, 'Remote code coverage needs cookies, so the module has to implement ' . Web::class . ' as well');
        return new self($container, $browser, $settings, $coverage);
    }

    private function url(): string
    {
        return rtrim($this->settings['coverage']['c3_url'] ?? $this->browser->_getUrl(), '/');
    }

    private function clear(): void
    {
        $this->isCleared = true;
        try {
            $this->request('clear');
        } catch (ModuleException $e) {
            $this->isRemote() && throw $e;
            is_dir($directory = Configuration::outputDir() . 'c3tmp') && FileSystem::doEmptyDir($directory);
        }
    }

    public function _before(TestInterface $test): void
    {
        // extensions may start the server right before the suite
        $this->isCleared || $this->clear();
        $this->cookie = array_filter([
            'CodeCoverage' => Descriptor::getTestSignature($test),
            'CodeCoverage_Suite' => $this->settings['name'],
            'CodeCoverage_Config' => $this->settings['coverage']['remote_config'] ?? null,
        ]);
        self::$active = $this;
        self::followSession();
    }

    public function _after(TestInterface $test): void
    {
        if (self::$active === null) { // _before() wasn't called, as another module failed
            return;
        }
        self::$active = null;
        try {
            $error = $this->browser->grabCookie(LocalServer::COVERAGE_COOKIE_ERROR);
        } catch (\Exception) {
            return;
        }
        if ($error) {
            $this->browser->resetCookie(LocalServer::COVERAGE_COOKIE_ERROR);
            throw new ModuleException($this, $error);
        }
    }

    public static function followSession(): void
    {
        self::$active?->sendCookie();
    }

    private function sendCookie(): void
    {
        $domain = $this->settings['coverage']['cookie_domain'] ?? parse_url($this->url(), PHP_URL_HOST) ?: 'localhost';
        if (class_exists(WebDriver::class) && $this->browser instanceof WebDriver) {
            $this->browser->amOnPage('/');
        }
        $value = str_replace(';', '\u003b', json_encode($this->cookie, JSON_THROW_ON_ERROR));
        $this->browser->setCookie(LocalServer::COVERAGE_COOKIE, $value, $domain === 'localhost' ? [] : ['domain' => $domain]);
        // the browser emulator sets the cookies of its configuration for each host
        $cookies = $this->browser->_getConfig('cookies');
        $cookies = array_filter(is_array($cookies) ? $cookies : [], static fn(mixed $cookie) => ($cookie['Name'] ?? null) !== LocalServer::COVERAGE_COOKIE);
        $this->browser->_setConfig(['cookies' => [...$cookies, ['Name' => LocalServer::COVERAGE_COOKIE, 'Value' => $value]]]);
    }

    private function fetchReports(): void
    {
        foreach (array_intersect_key(self::REMOTE_REPORTS, $this->coverage->reports) as [$action, $suffix]) {
            $content = $this->request($action);
            $path = Configuration::outputDir() . $this->suiteName() . $suffix;
            $this->coverage->remoteReports[] = codecept_relative_path($path);
            if (str_ends_with($suffix, '.xml')) {
                file_put_contents($path, $content);
                continue;
            }
            is_dir($path) ? FileSystem::doEmptyDir($path) : mkdir($path, 0o777, true);
            file_put_contents("$path.tar", $content);
            new \PharData("$path.tar")->extractTo($path);
            unlink("$path.tar");
        }
    }

    public function _afterSuite(): void
    {
        if (!$this->isCleared) { // no test has been run
            return;
        }
        if ($this->isRemote()) {
            $this->fetchReports();
            return;
        }
        $start = microtime(true);
        while (!$coverage = $this->fetchCoverage()) {
            if (microtime(true) - $start > self::SECONDS_TO_WAIT) {
                throw new ModuleException($this, 'No code coverage has been received from ' . self::withoutPassword($this->url()) . '. Is c3.php included by the application?');
            }
            usleep(100_000);
        }
        $this->coverage->merge($coverage);
    }

    private function fetchCoverage(): ?CodeCoverage
    {
        $file = Configuration::outputDir() . 'c3tmp/codecoverage.serialized';
        try {
            $this->request('serialized');
        } catch (ModuleException $e) {
            is_file($file) || throw $e;
        }
        if (!is_file($file) || ($serialized = file_get_contents($file)) === false) {
            return null;
        }
        $workDir = $this->settings['coverage']['work_dir'] ?? null;
        if ($workDir) {
            $workDir = rtrim($workDir, '/\\');
            $this->debug("Replacing all instances of $workDir/ with " . Configuration::projectDir());
            $serialized = preg_replace_callback(
                '~s:\d+:"' . preg_quote($workDir, '~') . '[/\\\\]([^"]*)"~',
                static fn(array $match) => 's:' . strlen(Configuration::projectDir() . $match[1]) . ':"' . Configuration::projectDir() . $match[1] . '"',
                $serialized,
            ) ?? $serialized;
        }
        preg_match_all('~[OCE]:\d+:"(SebastianBergmann\\\\[^":]+)~', $serialized, $classes);
        $coverage = @unserialize($serialized, ['allowed_classes' => array_unique($classes[1])]);
        return $coverage instanceof CodeCoverage ? $coverage : null;
    }

    private function isRemote(): bool
    {
        return (bool) ($this->settings['coverage']['remote'] ?? false);
    }

    private function suiteName(): string
    {
        $environment = $this->settings['current_environment'] ?? null;
        return ltrim(strtr($this->settings['namespace'], '\\', '.') . ".{$this->settings['name']}", '.') . ($environment ? " ($environment)" : '');
    }

    private function request(string $action): string
    {
        $options = $this->settings['coverage']['remote_context_options'] ?? [];
        $config = $this->settings['coverage']['remote_config'] ?? null;
        $options['http']['header'] = implode("\r\n", array_filter([
            ...array_map(trim(...), (array) ($options['http']['header'] ?? [])),
            LocalServer::COVERAGE_HEADER . ": $action",
            LocalServer::COVERAGE_HEADER_SUITE . ": {$this->settings['name']}",
            $config ? LocalServer::COVERAGE_HEADER_CONFIG . ": $config" : null,
        ]));
        $url = "{$this->url()}/c3/report/$action";
        $response = @file_get_contents($url, false, stream_context_create($options));
        if ($response === false) {
            $headers = http_get_last_response_headers() ?? [];
            $error = array_find($headers, static fn(string $header) => str_starts_with($header, LocalServer::COVERAGE_HEADER_ERROR)) ?? $headers[0] ?? null;
            throw new ModuleException($this, 'Remote coverage is not available at ' . self::withoutPassword($url) . '. ' . ($error === null ? 'Is c3.php included by the application?' : "The server answered: $error"));
        }
        return $response;
    }

    private static function withoutPassword(string $url): string
    {
        return preg_replace('~//[^/]*@~', '//...@', $url) ?? '...';
    }
}

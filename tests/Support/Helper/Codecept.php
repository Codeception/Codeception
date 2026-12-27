<?php

declare(strict_types=1);

namespace Tests\Support\Helper;

use Codeception\Module;
use Codeception\TestInterface;
use Codeception\Util\FileSystem;

final class Codecept extends Module
{
    public const string PASS = '{ $this->assertTrue(true); }';

    private string $project;

    private int $port;

    private string $output = '';

    private string $input = '';

    private array $phpOptions = [];

    /** @var array<string, string> */
    private array $environment = [];

    private int $exitCode = 0;

    /** @var resource|null */
    private $server;

    public function _beforeSuite(array $settings = []): void
    {
        $this->project = codecept_output_dir('project-' . getmypid());
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
    }

    public function _afterSuite(): void
    {
        is_dir($this->project) && FileSystem::deleteDir($this->project);
    }

    public function _before(TestInterface $test): void
    {
        is_dir($this->project) && FileSystem::deleteDir($this->project);
        FileSystem::copyDir(codecept_data_dir('project'), $this->project);
        file_put_contents("$this->project/port.php", "<?php return ['port' => $this->port];");
        $this->phpOptions = $this->environment = [];
        $this->output = $this->input = '';
        $this->exitCode = -1;
    }

    public function _after(TestInterface $test): void
    {
        $this->server && proc_terminate($this->server);
        $this->server = null;
    }

    public function amInAnEmptyProject(): void
    {
        FileSystem::doEmptyDir($this->project);
    }

    public function amInAProject(string $configuration): void
    {
        $this->amInAnEmptyProject();
        $this->writeProjectFile('codeception.yml', "paths: {output: out}\n$configuration");
    }

    public function writeTest(string $class, string $body, string $directory = 'Unit'): void
    {
        $this->writeProjectFile("tests/$directory/$class.php", "<?php\nuse Codeception\\Attribute as C;\nclass $class extends PHPUnit\\Framework\\TestCase { $body }");
    }

    public function willAutoload(string $class, string $file): void
    {
        $this->willPrepend("<?php spl_autoload_register(static fn(string \$class) => \$class === '$class' && require '$this->project/$file');");
    }

    public function willPrepend(string $code): void
    {
        file_put_contents("$this->project/prepend.php", $code);
        $this->phpOptions = ['-d', "auto_prepend_file=$this->project/prepend.php"];
    }

    public function haveNoPhpUnit(): void
    {
        $autoload = var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', true);
        $this->willPrepend(<<<PHP
            <?php (function () {
                \$isKept = static fn(string \$class) => !preg_match('~^(PHPUnit|SebastianBergmann\\\\\\\\(Comparator|Diff|Exporter|GlobalState|Invoker|Type))\\\\\\\\~', \$class);
                \$this->classMap = array_filter(\$this->classMap, \$isKept, ARRAY_FILTER_USE_KEY);
            })->call(require $autoload);
            PHP);
    }

    public function haveProgram(string $name, string $code): void
    {
        $this->writeProjectFile("bin/$name.php", "<?php $code");
        $this->writeProjectFile("bin/$name.bat", '@"' . PHP_BINARY . "\" \"%~dp0$name.php\" %*");
        $this->writeProjectFile("bin/$name", "#!/bin/sh\nexec '" . PHP_BINARY . "' '$this->project/bin/$name.php' \"$@\"\n");
        chmod("$this->project/bin/$name", 0o755);
        $this->haveVariable('PATH', "$this->project/bin" . PATH_SEPARATOR . getenv('PATH'));
    }

    public function haveVariable(string $name, string $value): void
    {
        $this->environment[$name] = $value;
    }

    public function willType(string ...$lines): void
    {
        $this->input = implode("\n", [...$lines, '']);
    }

    public function runCodecept(string ...$arguments): void
    {
        $this->execute($arguments);
    }

    public function runCodeceptInATerminal(string ...$arguments): void
    {
        (PHP_OS_FAMILY !== 'Windows' && @proc_open(['true'], [['pty']], $pipes)) || throw new \PHPUnit\Framework\SkippedWithMessageException('Needs a pseudo terminal');
        $this->environment += ['CI' => ''];
        $this->execute([...$arguments, '--colors'], descriptors: [['pty'], ['pty'], ['pty']]);
        $this->output = str_replace("\r\n", "\n", $this->output);
    }

    public function interruptCodecept(int $signal, string $file, string ...$arguments): void
    {
        extension_loaded('pcntl') || throw new \PHPUnit\Framework\SkippedWithMessageException('Needs the extension pcntl');
        $this->execute($arguments, function ($process) use ($signal, $file): void {
            for ($i = 0; $i < 250 && !file_exists("$this->project/$file"); $i++) {
                usleep(20_000);
            }
            proc_terminate($process, $signal);
        });
    }

    private function execute(array $arguments, ?callable $meanwhile = null, array $descriptors = [['pipe', 'r'], ['pipe', 'w'], ['redirect', 1]]): void
    {
        $process = proc_open(
            [PHP_BINARY, ...$this->phpOptions, dirname(__DIR__, 3) . '/codecept', ...$arguments, ...in_array('--colors', $arguments, true) ? [] : ['--no-colors']],
            $descriptors,
            $pipes,
            $this->project,
            // Windows doesn't tell PATH and Path apart
            ['SHELL_VERBOSITY' => '0'] + $this->environment + (PHP_OS_FAMILY === 'Windows' ? array_change_key_case(getenv(), CASE_UPPER) : getenv()),
        );
        fwrite($pipes[0], $this->input);
        fclose($pipes[0]);
        $this->input = '';
        $meanwhile && $meanwhile($process);
        $this->output = str_replace(PHP_EOL, "\n", (string) @stream_get_contents($pipes[1]));
        $this->exitCode = proc_close($process);
        $this->debug($this->output);
    }

    public function grabPort(): int
    {
        return $this->port;
    }

    public function startServer(string ...$options): void
    {
        copy(dirname(__DIR__, 3) . '/vendor/codeception/c3/c3.php', "$this->project/c3.php");
        $this->server = proc_open([PHP_BINARY, ...$options, '-S', "127.0.0.1:$this->port", 'index.php'], [1 => ['null'], 2 => ['null']], $pipes, $this->project, ['AUTOLOAD' => dirname(__DIR__, 3) . '/vendor/autoload.php'] + getenv());
        for ($i = 0; $i < 100 && !@fsockopen('127.0.0.1', $this->port); $i++) {
            usleep(20_000);
        }
    }

    public function seeSuccess(): void
    {
        $this->assertSame(0, $this->exitCode, $this->output);
    }

    public function seeFailure(): void
    {
        $this->assertSame(1, $this->exitCode, $this->output);
    }

    public function seeExitCode(int $code): void
    {
        $this->assertSame($code, $this->exitCode, $this->output);
    }

    public function seeInOutput(string $text): void
    {
        $this->assertStringContainsString(self::slashes($text), self::slashes($this->output));
    }

    public function dontSeeInOutput(string $text): void
    {
        $this->assertStringNotContainsString(self::slashes($text), self::slashes($this->output));
    }

    /** Paths contain backslashes on Windows. */
    private static function slashes(string $text): string
    {
        return strtr($text, DIRECTORY_SEPARATOR, '/');
    }

    /** @return string[] */
    public function grabProjectFiles(string $pattern): array
    {
        return glob("$this->project/$pattern");
    }

    public function grabProjectFile(string $file): string
    {
        $this->assertFileExists("$this->project/$file");
        return file_get_contents("$this->project/$file");
    }

    public function dontSeeProjectFile(string $file): void
    {
        $this->assertFileDoesNotExist("$this->project/$file");
    }

    public function grabOutput(): string
    {
        return $this->output;
    }

    public function writeProjectFile(string $file, string $content): void
    {
        is_dir(dirname("$this->project/$file")) || mkdir(dirname("$this->project/$file"), 0o777, true);
        file_put_contents("$this->project/$file", $content);
    }

    public function linkProjectFile(string $target, string $link): void
    {
        [$target, $link] = str_replace('/', DIRECTORY_SEPARATOR, ["$this->project/$target", "$this->project/$link"]);
        $isMissing = !file_exists($target) && touch($target); // Windows only links to what exists
        symlink($target, $link);
        $isMissing && unlink($target);
    }
}

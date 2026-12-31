<?php

declare(strict_types=1);

namespace Codeception\Lib;

use Codeception\Attribute\Group;
use Codeception\Codecept;
use Codeception\Exception\ConfigurationException;
use ReflectionProperty;

class ParamsLoaderTest extends \Codeception\Test\Unit
{
    #[Group('core')]
    public function testPhpConstantsInYamlFile()
    {
        $params = ParamsLoader::load(codecept_data_dir('params/params_constants.yml'));

        $this->assertSame(PHP_INT_MAX, $params['global']);
        $this->assertSame(Codecept::VERSION, $params['class']);
    }

    #[Group('core')]
    public function testTypedParamsInXmlFile()
    {
        $params = ParamsLoader::load(codecept_data_dir('params/params.xml'));

        $this->assertSame('val1', $params['KEY1']);
        $this->assertSame(8080, $params['KEY3']);
        $this->assertSame(1.5, $params['KEY4']);
        $this->assertSame(false, $params['KEY5']);
    }

    #[Group('core')]
    public function testInvalidBoolParamInXmlFileThrows()
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage("Invalid boolean value 'fasle' for parameter 'KEY1'");

        ParamsLoader::load(codecept_data_dir('params/params_invalid_bool.xml'));
    }

    #[Group('core')]
    public function testEnvParamsKeepEnvironmentVariablesReplacedByDotEnvFile()
    {
        $this->setEnvironmentVariable('CODECEPT_DOTENV_EXISTING', 'from_env');

        $params = ParamsLoader::load(codecept_data_dir('params/existing_vars.env'));
        $this->assertSame('from_file', $params['CODECEPT_DOTENV_EXISTING']);
        $this->assertSame('from_file', $params['CODECEPT_DOTENV_NEW']);

        $params = ParamsLoader::load('env');
        $this->assertSame('from_env', $params['CODECEPT_DOTENV_EXISTING']);
        $this->assertSame('from_file', $params['CODECEPT_DOTENV_NEW']);
    }

    #[Group('core')]
    public function testLaterDotEnvFileOverridesVariablesOfEarlierOne()
    {
        $this->setEnvironmentVariable('CODECEPT_DOTENV_EXISTING', 'from_env');

        ParamsLoader::load(codecept_data_dir('params/existing_vars.env'));
        $params = ParamsLoader::load(codecept_data_dir('params/existing_vars_override.env'));
        $this->assertSame('from_second_file', $params['CODECEPT_DOTENV_EXISTING']);
        $this->assertSame('from_second_file', $params['CODECEPT_DOTENV_NEW']);

        $params = ParamsLoader::load('env');
        $this->assertSame('from_env', $params['CODECEPT_DOTENV_EXISTING']);
        $this->assertSame('from_second_file', $params['CODECEPT_DOTENV_NEW']);
    }

    protected function _after(): void
    {
        foreach (['CODECEPT_DOTENV_EXISTING', 'CODECEPT_DOTENV_NEW'] as $name) {
            unset($_SERVER[$name], $_ENV[$name]);
            putenv($name);
        }
        (new ReflectionProperty(ParamsLoader::class, 'replacedEnvVars'))->setValue(null, []);
        (new ReflectionProperty(ParamsLoader::class, 'addedEnvVars'))->setValue(null, []);
    }

    private function setEnvironmentVariable(string $name, string $value): void
    {
        $_SERVER[$name] = $value;
        $_ENV[$name] = $value;
        putenv("{$name}={$value}");
    }
}

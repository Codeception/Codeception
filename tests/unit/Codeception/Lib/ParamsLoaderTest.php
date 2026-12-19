<?php

declare(strict_types=1);

namespace Codeception\Lib;

use Codeception\Attribute\Group;
use Codeception\Codecept;
use Codeception\Exception\ConfigurationException;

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
}

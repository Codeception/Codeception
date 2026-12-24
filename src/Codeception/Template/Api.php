<?php

declare(strict_types=1);

namespace Codeception\Template;

class Api extends SingleSuite
{
    public function setup()
    {
        $directory = $this->askForDirectory();
        $url = $this->ask('What is the URL of the API?', 'http://localhost/api');
        $this->addModulesToComposer(['REST', 'PhpBrowser']);
        $this->createSuite($directory, 'Api', <<<YAML
            modules:
                enabled:
                    - REST:
                        url: $url
                        depends: PhpBrowser
            step_decorators:
                - Codeception\\Step\\AsJson

            YAML, name: 'Api', test: <<<'PHP'
                public function tryApi(ApiTester $I): void
                {
                    $I->sendGet('/');
                    $I->seeResponseCodeIs(200);
                    $I->seeResponseIsJson();
                }
            PHP);
        $this->finish("Edit <bold>$directory/ApiCest.php</bold> to write your first tests of the API");
    }
}

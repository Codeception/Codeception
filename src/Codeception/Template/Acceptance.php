<?php

declare(strict_types=1);

namespace Codeception\Template;

class Acceptance extends SingleSuite
{
    public function setup()
    {
        $directory = $this->askForDirectory();
        $browser = $this->ask('Which browser should tests run in? Without one, PHP requests the pages', ['chrome', 'firefox', 'none']);
        $url = $this->ask('Where does the application run?', 'http://localhost');
        $module = $browser === 'none' ? "PhpBrowser:\n            url: $url" : "WebDriver:\n            url: $url\n            browser: $browser";
        $this->addModulesToComposer([strtok($module, ':')]);
        $this->createSuite($directory, 'Acceptance', <<<YAML
            modules:
                enabled:
                    - $module
            step_decorators:
                - Codeception\\Step\\ConditionalAssertion
                - Codeception\\Step\\TryTo
                - Codeception\\Step\\Retry

            YAML, <<<'YAML'
            extensions:
                enabled: [Codeception\Extension\RunFailed]
            params:
                - env

            YAML, name: 'Login', test: <<<'PHP'
                public function _before(AcceptanceTester $I): void
                {
                    $I->amOnPage('/');
                }

                public function signInSuccessfully(AcceptanceTester $I): void
                {
                    // write a positive login test
                }

                public function signInWithInvalidPassword(AcceptanceTester $I): void
                {
                    // write a negative login test
                }
            PHP);
        $this->finish(
            'Start the web server' . ($browser === 'none' ? '' : ' and Selenium, or the driver of the browser'),
            "Edit <bold>$directory/LoginCest.php</bold> to test the login of your application",
        );
    }
}

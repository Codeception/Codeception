<?php

declare(strict_types=1);

$codecept = 'php vendor/bin/codecept run';

$serve = static fn(array $roots, string $run) => "trap 'kill \$(jobs -p)' EXIT; "
    . implode('', array_map(static fn($port, $root) => "php -S 0.0.0.0:$port -t $root >/dev/null 2>&1 & ", array_keys($roots), $roots))
    . "sleep 0.3; $run";

$anonymizeLines = "sed -i -E 's/#L[0-9]+/#L/' docs/reference/*.md";

return [
    'targets' => [
        'AssertThrows' => ['core' => false, 'run' => 'php vendor/bin/phpunit'],
        'DomainAssert' => ['core' => false, 'run' => 'php vendor/bin/phpunit tests'],
        'Specify' => ['core' => false, 'run' => 'php vendor/bin/phpunit'],
        'Stub' => ['core' => false, 'run' => 'php vendor/bin/phpunit tests'],
        'Verify' => ['core' => false, 'require' => ['phpunit/phpunit' => '^11.5'], // calls assertions that PHPUnit 12 removed
            'run' => 'php vendor/bin/phpunit'],
        'lib-web' => ['core' => false, 'run' => 'php vendor/bin/phpunit tests/'],

        'lib-innerbrowser' => ['run' => $codecept],
        'module-amqp' => ['run' => $codecept],
        'module-asserts' => ['run' => $codecept],
        'module-cli' => ['run' => $codecept],
        'module-db' => ['run' => $codecept, 'env' => [
            'MYSQL_HOST' => '127.0.0.1', 'PG_HOST' => '127.0.0.1', 'PG_PASSWORD' => 'postgres', 'MSSQL_HOST' => '127.0.0.1', 'MSSQL_PASSWORD' => 'P@ssw0rd',
        ]],
        'module-doctrine' => ['run' => $codecept],
        'module-doctrine2' => ['run' => $codecept],
        'module-filesystem' => ['run' => $codecept],
        'module-ftp' => ['run' => $codecept, 'env' => ['SFTP_HOST' => '127.0.0.1', 'SFTP_PORT' => '2222', 'SFTP_ROOT' => '/upload']],
        'module-mongodb' => ['run' => $codecept],
        'module-phpbrowser' => ['run' => $serve([8000 => 'tests/data/app', 8010 => 'tests/data/rest'], $codecept), 'lock' => 'port 8000'],
        'module-queue' => ['run' => $codecept],
        'module-redis' => ['run' => $codecept],
        'module-rest' => ['run' => $codecept],
        'module-sequence' => ['run' => $codecept],
        'module-soap' => ['run' => $codecept],
        // its test cases expect the directory layout that the application had before 2.0.55
        'module-yii2' => ['require' => ['yiisoft/yii2-app-advanced' => '2.0.54'], 'run' => ['php vendor/bin/codecept build', $codecept]],
        // some of its tests declare the same #[Covers] twice, which PHPUnit warns about
        'robo-paracept' => ['run' => 'php vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/ --exclude-group example --stderr --do-not-fail-on-phpunit-warning'],
        'module-webdriver' => [
            'without' => 'testFailedSeeInPopup and testFailedDontSeeInPopup, which expect a message that PHPUnit has reworded',
            'lock' => 'port 8000', 'run' => [
            'php vendor/bin/codecept build',
            $serve([8000 => 'tests/data/app'], "$codecept --env headless --env chrome --filter '^(?!.*failed ?(dont ?)?see ?in ?popup)'"),
            ]],
        'module-playwright' => [
            'lock' => 'port 8000',
            // the version of playwright that matches the browser installed on this machine
            'install' => ['composer update -n --no-progress', 'npm i --no-save --no-audit --no-fund playwright@${PLAYWRIGHT_VERSION:-1.63.0}'],
            'run' => ['php vendor/bin/codecept build', $serve(
                [8000 => 'tests/data/app'],
                "{ node server.js >/dev/null 2>&1 & curl -s --retry 30 --retry-delay 1 --retry-connrefused http://localhost:8191/test/0; $codecept; }"
            )],
        ],

        'module-symfony' => ['run' => 'php vendor/bin/phpunit tests'],
        'symfony-module-tests' => [
            'repo' => 'symfony-module-tests', 'branch' => '8.2', 'modules' => ['module-symfony'],
            // the event profiler needs symfony/stopwatch, which it got through the linters that the harness leaves out
            'require' => ['phpunit/phpunit' => '^12.5', 'symfony/stopwatch' => '*'],
            'install' => ['composer update -n --no-progress', 'php bin/console doctrine:schema:update --force', 'php bin/console doctrine:fixtures:load --quiet', 'APP_ENV=test php bin/console cache:warmup'],
            'run' => "$codecept Functional",
        ],
        'laravel-module-tests' => [
            'repo' => 'laravel-module-tests', 'branch' => '12.x', 'modules' => ['module-laravel'], 'require' => ['phpunit/phpunit' => '^12.5'],
            'install' => ['composer update -n --no-progress', 'cp .env.testing .env', 'php artisan config:cache', 'touch database/database.sqlite', 'php artisan migrate --seed --env=testing --force'],
            'run' => "$codecept Functional",
        ],
        'lumen-module-tests' => [
            'repo' => 'lumen-module-tests', 'branch' => 'codeception5', 'modules' => ['module-lumen'], 'require' => ['phpunit/phpunit' => '^12.5'],
            'install' => ['composer update -n --no-progress', 'cp .env.testing .env', 'php artisan cache:clear', 'touch database/database.sqlite', 'php artisan migrate --seed --env=testing --force'],
            'run' => ['php vendor/bin/codecept build', "$codecept Functional"],
        ],
        'module-laminas' => [
            'install' => [
                '[ -d framework-tests ] || git clone -q --depth 1 --recursive -b 5.0 https://github.com/Naktibalda/codeception-laminas-tests framework-tests',
                'composer update -n --no-progress',
                // the application's cache configuration isn't compatible with later versions of doctrine-module
                'composer update -d framework-tests -n --no-progress --no-dev --ignore-platform-req=php+ --with doctrine/doctrine-module:^5.3',
                '(cd framework-tests && php vendor/bin/doctrine-module orm:schema-tool:drop --force && php vendor/bin/doctrine-module orm:schema-tool:create)',
            ],
            // the bootstrap file loads the vendor directory of the application
            'run' => ['php vendor/bin/codecept build -c framework-tests', "$codecept functional -c framework-tests -o 'bootstrap: _bootstrap.php'"],
        ],
        'module-mezzio' => [
            'install' => [
                '[ -d framework-tests ] || git clone -q --depth 1 -b 5.0 https://github.com/Naktibalda/codeception-mezzio-tests framework-tests',
                'composer update -n --no-progress',
                'composer remove -d framework-tests -n --dev --no-update codeception/codeception codeception/module-cli codeception/module-asserts codeception/module-rest codeception/module-mezzio roave/security-advisories squizlabs/php_codesniffer',
                'composer config -d framework-tests prefer-stable true',
                'composer update -d framework-tests -n --no-progress --ignore-platform-req=php+',
            ],
            'run' => "$codecept functional -c framework-tests",
        ],
        'module-phalcon5' => [
            'without' => '9 tests that call `new Unit()`, whose constructor PHPUnit 12 made final and requires an argument',
            'require' => ['phalcon/ide-stubs' => '^5.9'],
            'install' => ['composer update -n --no-progress', 'sed s/=password/=/ .env.example > .env'],
            'run' => ['php vendor/bin/codecept build', "$codecept unit --filter 'test(Construct|Parts|Start|SetOptions|Name|Setters|Initialize)$'"],
        ],
        'VisualCeption' => [
            'require' => ['phpunit/phpunit' => '^12.5', 'codeception/module-webdriver' => '^4.0'],
            'run' => [
                'php vendor/bin/codecept build -c tests/integration/',
                // port 4444 belongs to Selenium
                '(' . $serve(['8080' => 'tests/integration/html'], "$codecept -c tests/integration/ -o 'modules: config: WebDriver: port: 4445'") . ')',
                'php vendor/bin/phpunit tests/unit/',
            ],
        ],

        'untested-modules' => [
            'source' => __DIR__ . '/untested-modules',
            'modules' => ['module-apc', 'module-datafactory', 'module-memcache', 'MockeryModule'],
            'run' => [
                'php -d apc.enable_cli=1 vendor/bin/codecept run Cache',
                "$codecept Data",
                "$codecept Mocks --skip-group unmet",
                "$codecept Mocks -g unmet --no-colors | grep -q 'Tests: 2, .*Errors: 2'",
            ],
        ],

        'retrocompatibility' => [
            'source' => __DIR__ . '/retrocompatibility',
            'install' => [
                '[ -d ../.core-tests ] || (git init -q ../.core-tests && cd ../.core-tests && git sparse-checkout set --no-cone /tests/'
                    . ' && git fetch -q --filter=blob:none --depth 1 https://github.com/Codeception/Codeception 449e578ad17699a7b02952b14992c75618402c50 && git checkout -q FETCH_HEAD)',
                'rm -rf tests src && cp -r ../.core-tests/tests tests'
                    . ' && cp -r ' . dirname(__DIR__) . '/{src,autoload.php} .',
                'composer update -n --no-progress',
            ],
            'run' => ['export PHP_INI_SCAN_DIR=:$PWD/php.d', 'php codecept build', $serve([8008 => 'tests/data/app'], 'php codecept run cli,unit,coverage')],
        ],

        'codeception.github.com' => [
            'require' => ['codeception/module-yii2' => '^1.1'], // the site is built with PHP 8.2, which later versions don't support
            'install' => [
                'composer update -n --no-progress',
                $anonymizeLines,
                'rm -rf .git && git init -q && git add -Af docs _includes && git -c user.name=ecosystem -c user.email=ecosystem@localhost commit -qm published',
            ],
            'run' => [
                'git checkout -q -- docs _includes',
                ...array_map(static fn($part) => "php vendor/bin/robo build:docs-$part", ['modules', 'utils', 'commands', 'stub', 'api', 'extensions']),
                $anonymizeLines,
                'git --no-pager diff --exit-code && echo "OK (all pages are the same)"',
            ],
        ],
    ],
    'excluded' => [
        'module-angularjs' => 'requires PHP < 8.0 and core ^4, its overrides are incompatible with the current module-webdriver',
        'module-phalcon4' => 'requires core ^4, uses classes of Phalcon 4 that Phalcon 5 removed (see module-phalcon5)',
        'phalcon-demo' => 'requires PHP < 8.0 and Phalcon 3/4 classes',
        'symfony-demo' => 'requires PHP 7.1 and core ^4',
        'yii2-tests' => 'written for core 2.4, moved into module-yii2',
        'sample-l4-app' => 'Laravel 4, which needs ext-mcrypt',
        'codeception-laravel5-sample' => 'requires fzaninotto/faker, which stops at PHP 7',
        'codeception-lumen-sample' => 'requires fzaninotto/faker, which stops at PHP 7',
        'AspectMock' => 'its dependencies (goaop/framework 4, symfony/finder, PHPUnit 9) exclude each other',
        'WordPress-plugin-testing' => 'bundles a WordPress of 2013, which PHP 8 cannot parse',
        'phpunit-wrapper' => 'abandoned adapter for PHPUnit 9, replaced by this package',

        'c3' => 'its CI runs the suite of Codeception 5; covered by tests/ of this repository',
        'lib-asserts' => 'no tests; exercised by module-asserts',
        'lib-xml' => 'no tests; exercised by module-soap',
        'util-universalframework' => 'no tests; exercised by lib-innerbrowser and module-soap',
        'module-laravel5, module-zf2, module-zendexpressive, module-phalcon' => 'no tests, abandoned, require core ^4',
        'Aerospike-module, Doctrine1Module, symfony1module, YiiBridge, Notifier' => 'no tests, single files for core 1 to 3',
        'dbh-module, psr7-module' => 'empty repositories',
        'util-rest-app, util-robohelpers' => 'fixtures and build helpers',
        'codeception-guide-ru, docs.pt_BR' => 'documentation',
        'PhantomJsEnv, SeleniumEnv, codeceptjs-demo, codepress, e2cloud' => 'Docker images and JavaScript',
    ],
];

<?php

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

$config = new Configuration();

return $config
    // No Composer autoload section: list the code to scan.
    ->addPathToScan(__DIR__, isDev: false)
    ->addPathsToExclude([
        __DIR__.'/class/vendor',
        __DIR__.'/tpl',
        __DIR__.'/tmp',
        __DIR__.'/tools',
        __DIR__.'/.php-cs-fixer.dist.php',
        __DIR__.'/composer-dependency-analyser.php',
    ])
    // The project's own classes and the constants Config defines at runtime
    // are loaded by class/Autoload.class.php, not by Composer.
    ->ignoreUnknownClassesRegex('~^NERDZ\\\\Core\\\\~')
    // knplabs/github-api finds its HTTP client through php-http/discovery:
    // Guzzle and its PSR-17 factories are that client, never referenced by name.
    ->ignoreErrorsOnPackages(
        ['guzzlehttp/guzzle', 'http-interop/http-factory-guzzle'],
        [ErrorType::UNUSED_DEPENDENCY]
    )
    // pdo_pgsql is only selected by the 'pgsql:' DSN in Db. apcu and gd are
    // used, but the analyser can see an extension's functions only when it is
    // loaded: a PHP without them would report them unused.
    ->ignoreErrorsOnExtensions(
        ['ext-pdo_pgsql', 'ext-apcu', 'ext-gd'],
        [ErrorType::UNUSED_DEPENDENCY]
    );

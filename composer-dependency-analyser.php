<?php

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

$config = new Configuration();

// pdo_pgsql is only selected by the 'pgsql:' DSN in Db, so the analyser never
// sees it used. It sees apcu and gd used only when they are loaded: on a PHP
// without them, it would call them unused.
$unseenExtensions = ['ext-pdo_pgsql'];
foreach (['apcu', 'gd'] as $extension) {
    if (!extension_loaded($extension)) {
        $unseenExtensions[] = "ext-{$extension}";
    }
}

return $config
    // No Composer autoload section: list the code to scan.
    ->addPathToScan(__DIR__, isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->addPathsToExclude([
        __DIR__.'/class/vendor',
        __DIR__.'/tpl',
        __DIR__.'/tmp',
        __DIR__.'/tools',
        __DIR__.'/.php-cs-fixer.dist.php',
        __DIR__.'/composer-dependency-analyser.php',
        __DIR__.'/rector.php',
    ])
    // The project's own classes and the constants Config defines at runtime
    // are loaded by class/Autoload.class.php, not by Composer.
    ->ignoreUnknownClassesRegex('~^NERDZ\\\\Core\\\\~')
    // the one-off tools of tools/ (the old BBCode renderer, for its tests) are not scanned
    ->ignoreUnknownClassesRegex('~^NERDZ\\\\Tools\\\\~')
    // Guzzle is also the HTTP client knplabs/github-api finds through
    // php-http/discovery; WebPush uses it by name.
    ->ignoreErrorsOnExtensions($unseenExtensions, [ErrorType::UNUSED_DEPENDENCY]);

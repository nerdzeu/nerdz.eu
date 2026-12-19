<?php

/*
 * PHPUnit bootstrap. class/Autoload.class.php also reads config.json and starts a
 * session, so the tests load the NERDZ\Core classes they use with this autoloader,
 * which only maps names to files: test classes that need no configuration.
 */

require_once dirname(__DIR__).'/class/vendor/autoload.php';

spl_autoload_register(function (string $class): void {
    $prefix = 'NERDZ\\Core\\';
    if (!str_starts_with($class, $prefix) || str_contains(substr($class, strlen($prefix)), '\\')) {
        return;
    }
    $file = dirname(__DIR__).'/class/'.substr($class, strlen($prefix)).'.class.php';
    if (is_readable($file)) {
        require_once $file;
    }
});

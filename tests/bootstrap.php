<?php

/*
 * PHPUnit bootstrap: the site's classes, loaded by class/Autoload.class.php with a
 * test configuration (tests/Site.php). It runs before PHPUnit prints anything: the
 * session Autoload starts needs that.
 */

require_once dirname(__DIR__).'/class/vendor/autoload.php';
require_once __DIR__.'/Site.php';

NERDZ\Core\Tests\Site::boot();

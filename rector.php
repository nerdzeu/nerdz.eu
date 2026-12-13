<?php

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([__DIR__])
    ->withSkip([__DIR__.'/class/vendor', __DIR__.'/tpl', __DIR__.'/tmp', __DIR__.'/ssltmp'])
    // every PHP-version rule up to the "php" constraint in composer.json (8.6)
    ->withPhpSets();

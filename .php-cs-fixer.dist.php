<?php

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['class/vendor', 'tpl', 'tmp', 'ssltmp', 'data'])
    ->name('*.php');

return (new PhpCsFixer\Config())
    ->setRules(['@PSR12' => true])
    // composer.json allows PHP 8.1 and up; PSR-12 rules emit nothing newer
    ->setUnsupportedPhpVersionAllowed(true)
    ->setFinder($finder);

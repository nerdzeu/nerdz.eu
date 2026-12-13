<?php

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['class/vendor', 'tpl', 'tmp', 'ssltmp', 'data'])
    ->name('*.php');

return (new PhpCsFixer\Config())
    ->setRules(['@PSR12' => true])
    // PHP CS Fixer 3.95 parses PHP up to 8.5. The code has no 8.6-only syntax
    // yet, so running on 8.6 is safe; drop this once a release supports 8.6,
    // and before using 8.6 syntax such as partial application (foo(?, 1)).
    ->setUnsupportedPhpVersionAllowed(true)
    ->setFinder($finder);

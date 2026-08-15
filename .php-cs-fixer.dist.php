<?php

$finder = (new PhpCsFixer\Finder())
    ->in([
        __DIR__.'/app',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])
    // tests/_output holds the generated coverage reports — the HTML one alone
    // is thousands of files, and linting them would make `make cs-check` crawl.
    ->exclude('_output')
    ->append([
        __DIR__.'/bootstrap/app.php',
    ]);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(false)
    ->setRules([
        '@PSR12' => true,
    ])
    ->setFinder($finder);

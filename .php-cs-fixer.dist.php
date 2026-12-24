<?php

$finder = PhpCsFixer\Finder::create()
    ->in([__DIR__ . '/ext', __DIR__ . '/src', __DIR__ . '/tests', __DIR__ . '/tools'])
    ->exclude(['_data', '_generated', '_output', 'vendor'])
    ->append([__FILE__, __DIR__ . '/app.php', __DIR__ . '/autoload.php']);

return (new PhpCsFixer\Config())->setFinder($finder)->setRules([
    '@PSR12' => true,
    'array_syntax' => ['syntax' => 'short'],
    'function_declaration' => ['closure_fn_spacing' => 'none'],
    'no_unused_imports' => true,
    'nullable_type_declaration_for_default_null_value' => true,
]);

<?php

declare(strict_types=1);

$finder = PhpCsFixer\Finder::create()
    ->in([__DIR__ . '/ext', __DIR__ . '/src', __DIR__ . '/tests', __DIR__ . '/tools'])
    ->exclude(['_data', '_generated', '_output', 'vendor'])
    ->append([__FILE__, __DIR__ . '/app.php', __DIR__ . '/autoload.php']);

return new PhpCsFixer\Config()->setFinder($finder)->setRiskyAllowed(true)->setRules([
    '@PER-CS3x0' => true,
    '@PER-CS3x0:risky' => true,
    '@PHP8x4Migration' => true,
    '@PHP8x4Migration:risky' => true,
    // contradict PSR-12, which phpcs checks
    'single_line_empty_body' => false,
    'types_spaces' => ['space_multiple_catch' => 'single'],
    // the seed of a run has to stay reproducible
    'random_api_migration' => false,
    // projects override methods without a return type
    'void_return' => false,

    'date_time_immutable' => true,
    'dir_constant' => true,
    'is_null' => true,
    'lambda_not_used_import' => true,
    'logical_operators' => true,
    'no_extra_blank_lines' => true,
    'no_null_property_initialization' => true,
    'no_superfluous_elseif' => true,
    'no_unneeded_braces' => true,
    'no_unneeded_control_parentheses' => true,
    'no_unneeded_import_alias' => true,
    'no_unreachable_default_argument_value' => true,
    'no_unused_imports' => true,
    'no_useless_concat_operator' => true,
    'no_useless_else' => true,
    'no_useless_nullsafe_operator' => true,
    'no_useless_return' => true,
    'no_useless_sprintf' => true,
    'nullable_type_declaration_for_default_null_value' => true,
    'ordered_imports' => true,
    'php_unit_attributes' => true,
    'php_unit_construct' => true,
    'php_unit_dedicate_assert' => true,
    'protected_to_private' => true,
    'regular_callable_call' => true,
    'return_assignment' => true,
    'self_static_accessor' => true,
    'simplified_if_return' => true,
    'single_quote' => true,
    'static_lambda' => true,
    'strict_comparison' => true,
    'strict_param' => true,
    'use_arrow_functions' => true,
]);

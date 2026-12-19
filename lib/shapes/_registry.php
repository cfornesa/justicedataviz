<?php
// Specs return an array. validate receives the decoded envelope and throws on failure.
// coverage_required maps start/end to 'date', 'year', or 'nullable' (date or null).
function jdv_shape(string $slug, ?string $directory = null): array
{
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
        throw new RuntimeException('Invalid exhibit slug');
    }
    $path = ($directory ?? __DIR__) . '/' . $slug . '.php';
    if (!is_file($path)) {
        throw new RuntimeException('Unknown exhibit');
    }
    $spec = require $path;
    foreach (['layer', 'required_fields', 'record_required_fields', 'coverage_required', 'totals_required', 'validate'] as $key) {
        if (!is_array($spec) || !array_key_exists($key, $spec)) {
            throw new RuntimeException('Invalid shape specification');
        }
    }
    if (!is_string($spec['layer']) || !is_callable($spec['validate'])) {
        throw new RuntimeException('Invalid shape specification');
    }
    return $spec;
}

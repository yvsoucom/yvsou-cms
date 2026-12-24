<?php
/**
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

$decode = static function (string $value): array {
    if (trim($value) === '') return [];
    $decoded = json_decode($value, true);
    return is_array($decoded) ? $decoded : [];
};

return [
    // Static routing only: no database instance registry or lifecycle state.
    'services' => $decode((string) env('PLUGIN_SERVICES_JSON', '{}')),
    // Per-plugin shared bearer secrets used only for plugin -> Core introspection.
    'credentials' => $decode((string) env('PLUGIN_CREDENTIALS_JSON', '{}')),
    'health_path' => '/api/v1/health',
    'shortcode_path' => '/api/v1/core/shortcodes/render',
    'filter_path' => '/api/v1/core/filters/apply',
    'connect_timeout' => 2,
    'timeout' => 4,
    'health_cache_seconds' => 30,
];

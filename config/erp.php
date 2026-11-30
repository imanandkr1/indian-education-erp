<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Tenancy Mode
    |--------------------------------------------------------------------------
    | saas       — Multi-tenant SaaS; each institution gets its own database.
    | standalone — Single-institution self-hosted; routes through the same
    |              tenant-aware architecture pointing to a dedicated DB.
    */
    'tenancy_mode' => env('TENANCY_MODE', 'saas'),

    /*
    |--------------------------------------------------------------------------
    | Central Domain
    |--------------------------------------------------------------------------
    | The domain that serves the central control plane (Filament back-office).
    | Requests to this domain bypass tenant identification and hit the central DB.
    */
    'central_domain' => env('CENTRAL_DOMAIN', 'localhost'),

    /*
    |--------------------------------------------------------------------------
    | Standalone Tenant ID
    |--------------------------------------------------------------------------
    | When TENANCY_MODE=standalone, this tenant ID is used to auto-resolve the
    | tenant on every request. Leave null for SaaS mode.
    */
    'standalone_tenant_id' => env('STANDALONE_TENANT_ID'),

    /*
    |--------------------------------------------------------------------------
    | Blind Index Key
    |--------------------------------------------------------------------------
    | A 32-byte hex key used for HMAC-SHA256 blind indexes on encrypted PII
    | columns (e.g., apaar_id_hash, pan_number_hash). Rotate with key ceremony;
    | rotated keys require re-hashing all affected rows before switching.
    | NEVER log this value or expose it in API responses.
    */
    'blind_index_key_v1' => env('BLIND_INDEX_KEY_V1'),
    'blind_index_key_v2' => env('BLIND_INDEX_KEY_V2'),

];

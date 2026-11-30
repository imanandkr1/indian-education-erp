<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models\Central;

use App\Support\Database\CentralConnection;
use Stancl\Tenancy\Database\Models\Domain as BaseDomain;

/**
 * Domain (Central DB model)
 *
 * Represents a hostname that maps to a Tenant (Institution).
 *
 * Table: domains (Central DB)
 *
 * AGENTS.md Rule 1: Explicitly uses CentralConnection.
 */
class Domain extends BaseDomain
{
    use CentralConnection;

    /**
     * Mass-assignable attributes.
     *
     * @var list<string>
     */
    protected $fillable = [
        'domain',
        'tenant_id',
        'is_primary',
        'is_custom_domain',
    ];

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'is_custom_domain' => 'boolean',
        ];
    }
}

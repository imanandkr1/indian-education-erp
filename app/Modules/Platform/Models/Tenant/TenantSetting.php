<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TenantSetting (Tenant DB model — institution/campus scoped configuration).
 *
 * @property int $id
 * @property int|null $campus_id
 * @property string $setting_group
 * @property string $setting_key
 * @property array<string, mixed>|null $setting_value_json
 * @property bool $is_encrypted
 */
class TenantSetting extends TenantModel
{
    protected $table = 'tenant_settings';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'setting_group',
        'setting_key',
        'setting_value_json',
        'is_encrypted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'setting_value_json' => 'array',
            'is_encrypted' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Campus, $this>
     */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }
}

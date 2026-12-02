<?php

declare(strict_types=1);

namespace App\Modules\Student\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * CertificateTemplate (Tenant DB model — Bilingual placeholder-driven PDF templates).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $certificate_type
 * @property string $html_template
 * @property string $locale
 * @property bool $is_active
 */
class CertificateTemplate extends TenantModel
{
    protected $table = 'certificate_templates';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'certificate_type',
        'html_template',
        'locale',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<CertificateIssue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(CertificateIssue::class, 'certificate_template_id');
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Student\Models\Tenant;

use App\Modules\IAM\Models\Tenant\ParentalConsent;
use App\Modules\IAM\Models\Tenant\User;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Guardian (Tenant DB model — Parent / Legal Guardian family anchor).
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $full_name
 * @property string $primary_phone
 * @property string|null $alternate_phone
 * @property string|null $email
 * @property string|null $address_line
 * @property string|null $occupation
 */
class Guardian extends TenantModel
{
    use SoftDeletes;

    protected $table = 'guardians';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'full_name',
        'primary_phone',
        'alternate_phone',
        'email',
        'address_line',
        'occupation',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsToMany<Student, $this>
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'guardian_student', 'guardian_id', 'student_id')
            ->withPivot(['relationship', 'is_primary_payer', 'is_emergency_contact'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<ParentalConsent, $this>
     */
    public function parentalConsents(): HasMany
    {
        return $this->hasMany(ParentalConsent::class, 'guardian_id');
    }
}

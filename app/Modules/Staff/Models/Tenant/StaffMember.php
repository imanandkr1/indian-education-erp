<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models\Tenant;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Casts\EncryptedPaisaCast;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * StaffMember (Tenant DB model — Teaching & Non-Teaching Staff).
 *
 * Security (AGENTS.md Rules 3 & 4):
 *  - Encrypted PAN/bank/IFSC + EncryptedPaisaCast salaries stored strictly in TEXT columns.
 *  - Deterministic HMAC-SHA256 blind index (`pan_number_hash`, CHAR(64)) for exact search.
 *
 * @property int $id
 * @property int $primary_campus_id
 * @property int|null $user_id
 * @property int|null $staff_department_id
 * @property string $staff_code
 * @property string $full_name
 * @property string $designation
 * @property string $staff_category
 * @property Carbon $joining_on
 * @property string $status
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $pan_number
 * @property string|null $pan_number_hash
 * @property string|null $bank_account_number
 * @property string|null $ifsc_code
 * @property int|null $encrypted_base_salary_paisa
 * @property int|null $encrypted_allowances_paisa
 * @property int|null $encrypted_gross_salary_paisa
 * @property string|null $photo_s3_path
 */
class StaffMember extends TenantModel
{
    use SoftDeletes;

    protected $table = 'staff_members';

    /**
     * @var list<string>
     */
    protected $hidden = [
        'pan_number',
        'pan_number_hash',
        'bank_account_number',
        'ifsc_code',
        'encrypted_base_salary_paisa',
        'encrypted_allowances_paisa',
        'encrypted_gross_salary_paisa',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'primary_campus_id',
        'user_id',
        'staff_department_id',
        'staff_code',
        'full_name',
        'designation',
        'staff_category',
        'joining_on',
        'status',
        'phone',
        'email',
        'pan_number',
        'pan_number_hash',
        'bank_account_number',
        'ifsc_code',
        'encrypted_base_salary_paisa',
        'encrypted_allowances_paisa',
        'encrypted_gross_salary_paisa',
        'photo_s3_path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'primary_campus_id' => 'integer',
            'user_id' => 'integer',
            'staff_department_id' => 'integer',
            'joining_on' => 'date',
            'pan_number' => 'encrypted',
            'bank_account_number' => 'encrypted',
            'ifsc_code' => 'encrypted',
            'encrypted_base_salary_paisa' => EncryptedPaisaCast::class,
            'encrypted_allowances_paisa' => EncryptedPaisaCast::class,
            'encrypted_gross_salary_paisa' => EncryptedPaisaCast::class,
        ];
    }

    /**
     * @return BelongsTo<Campus, $this>
     */
    public function primaryCampus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'primary_campus_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<StaffDepartment, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(StaffDepartment::class, 'staff_department_id');
    }

    /**
     * @return HasMany<StaffQualification, $this>
     */
    public function qualifications(): HasMany
    {
        return $this->hasMany(StaffQualification::class, 'staff_member_id');
    }

    /**
     * @return HasMany<StaffSubjectAllocation, $this>
     */
    public function subjectAllocations(): HasMany
    {
        return $this->hasMany(StaffSubjectAllocation::class, 'staff_member_id');
    }
}

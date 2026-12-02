<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\IAM\Models\Tenant\TenantPermission;
use App\Modules\IAM\Models\Tenant\TenantRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds the canonical 9 Tenant roles and permission matrix from
 * docs/05-role-permission-matrix.md inside the active Tenant DB.
 */
class RolePermissionSeeder extends Seeder
{
    /**
     * @var array<string, list<string>>
     */
    public const ROLE_PERMISSION_MATRIX = [
        'organisation_admin' => [
            'institution.view',
            'campus.view',
            'users.view',
            'users.manage',
            'roles.assign_high_privilege',
            'approvals.view',
            'approval.decide',
            'audit_logs.view',
            'audit_logs.export',
            'pii.reveal.apaar_id',
            'academics.view',
            'students.view',
            'certificates.view',
            'staff.view',
            'attendance.view',
            'finance.view',
            'lms.view',
            'exams.view',
            'circulars.view',
        ],
        'school_admin' => [
            'institution.view',
            'institution.manage',
            'campus.view',
            'campus.manage',
            'users.view',
            'users.manage',
            'approvals.view',
            'audit_logs.view',
            'pii.reveal.apaar_id',
            'pii.reveal.social_category',
            'pii.reveal.bpl_status',
            'pii.reveal.blood_group',
            'pii.reveal.pan_number',
            'pii.reveal.bank_account_number',
            'pii.reveal.salary',
            'pii.reveal.guardian_contact',
            'pii.reveal.phone',
            'pii.reveal.email',
            'academics.view',
            'academics.manage',
            'academics.lock_manage',
            'students.view',
            'students.manage',
            'students.import',
            'certificates.view',
            'certificates.issue',
            'rollover.execute',
            'staff.view',
            'staff.manage',
            'attendance.view',
            'attendance.mark',
            'finance.view',
            'finance.concession_make',
            'finance.reversal_make',
            'lms.view',
            'exams.view',
            'exams.manage',
            'report_cards.generate',
            'circulars.view',
            'circulars.manage',
            'consents.view',
        ],
        'principal' => [
            'institution.view',
            'institution.manage',
            'campus.view',
            'users.view',
            'roles.assign_high_privilege',
            'approvals.view',
            'approval.decide',
            'audit_logs.view',
            'audit_logs.export',
            'pii.reveal.apaar_id',
            'pii.reveal.social_category',
            'pii.reveal.bpl_status',
            'pii.reveal.blood_group',
            'pii.reveal.pan_number',
            'pii.reveal.bank_account_number',
            'pii.reveal.salary',
            'pii.reveal.guardian_contact',
            'pii.reveal.phone',
            'pii.reveal.email',
            'academics.view',
            'academics.manage',
            'academics.lock_manage',
            'students.view',
            'students.manage',
            'certificates.view',
            'certificates.issue',
            'staff.view',
            'staff.manage',
            'attendance.view',
            'attendance.approve',
            'finance.view',
            'finance.reconcile',
            'lms.view',
            'exams.view',
            'exams.manage',
            'marks.modify_approve',
            'report_cards.generate',
            'circulars.view',
            'circulars.manage',
            'consents.view',
        ],
        'academic_coordinator' => [
            'institution.view',
            'campus.view',
            'approvals.view',
            'approval.decide',
            'academics.view',
            'academics.manage',
            'academics.lock_manage',
            'students.view',
            'certificates.view',
            'staff.view',
            'staff.manage',
            'attendance.view',
            'attendance.mark',
            'attendance.approve',
            'lms.view',
            'exams.view',
            'exams.manage',
            'marks.enter',
            'marks.modify_approve',
            'report_cards.generate',
            'circulars.view',
            'circulars.manage',
        ],
        'accountant' => [
            'institution.view',
            'campus.view',
            'audit_logs.view',
            'pii.reveal.bpl_status',
            'pii.reveal.pan_number',
            'pii.reveal.bank_account_number',
            'pii.reveal.salary',
            'pii.reveal.guardian_contact',
            'pii.reveal.phone',
            'pii.reveal.email',
            'academics.view',
            'students.view',
            'certificates.view',
            'staff.view',
            'finance.view',
            'finance.collect',
            'finance.concession_make',
            'finance.reversal_make',
            'finance.reconcile',
            'finance.tally_export',
            'circulars.view',
        ],
        'class_teacher' => [
            'institution.view',
            'campus.view',
            'pii.reveal.blood_group',
            'pii.reveal.guardian_contact',
            'pii.reveal.phone',
            'pii.reveal.email',
            'academics.view',
            'students.view',
            'staff.view',
            'attendance.view',
            'attendance.mark',
            'lms.view',
            'lms.manage',
            'exams.view',
            'marks.enter',
            'circulars.view',
            'circulars.manage',
        ],
        'subject_teacher' => [
            'institution.view',
            'campus.view',
            'academics.view',
            'students.view',
            'staff.view',
            'attendance.view',
            'attendance.mark',
            'lms.view',
            'lms.manage',
            'exams.view',
            'marks.enter',
            'circulars.view',
        ],
        'guardian' => [
            'pii.reveal.apaar_id',
            'pii.reveal.social_category',
            'pii.reveal.bpl_status',
            'pii.reveal.blood_group',
            'pii.reveal.guardian_contact',
            'academics.view',
            'students.view',
            'certificates.view',
            'attendance.view',
            'finance.view',
            'finance.collect',
            'lms.view',
            'exams.view',
            'circulars.view',
            'consents.manage',
        ],
        'student' => [
            'academics.view',
            'students.view',
            'certificates.view',
            'attendance.view',
            'lms.view',
            'lms.submit',
            'exams.view',
            'circulars.view',
        ],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $allPermissions = collect(self::ROLE_PERMISSION_MATRIX)
            ->flatten()
            ->unique()
            ->values();

        foreach ($allPermissions as $permissionName) {
            TenantPermission::findOrCreate($permissionName, 'web');
        }

        foreach (self::ROLE_PERMISSION_MATRIX as $roleName => $permissionNames) {
            $role = TenantRole::findOrCreate($roleName, 'web');
            $role->syncPermissions($permissionNames);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

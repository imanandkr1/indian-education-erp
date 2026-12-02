<?php

declare(strict_types=1);

namespace App\Modules\Student\Providers;

use App\Modules\IAM\Services\ApprovalService;
use App\Modules\Student\Actions\RequestCertificateCancellationAction;
use App\Modules\Student\Actions\RequestTransferCertificateAction;
use App\Modules\Student\Contracts\DuesClearanceCheckerInterface;
use App\Modules\Student\Contracts\NullDuesClearanceChecker;
use App\Modules\Student\Handlers\CancelCertificateApprovalHandler;
use App\Modules\Student\Handlers\IssueTransferCertificateApprovalHandler;
use App\Modules\Student\Models\Tenant\AdmissionApplication;
use App\Modules\Student\Models\Tenant\AdmissionEnquiry;
use App\Modules\Student\Models\Tenant\CertificateIssue;
use App\Modules\Student\Models\Tenant\CertificateTemplate;
use App\Modules\Student\Models\Tenant\Guardian;
use App\Modules\Student\Models\Tenant\SessionRolloverBatch;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Models\Tenant\StudentImportBatch;
use App\Modules\Student\Policies\AdmissionApplicationPolicy;
use App\Modules\Student\Policies\AdmissionEnquiryPolicy;
use App\Modules\Student\Policies\CertificateIssuePolicy;
use App\Modules\Student\Policies\CertificateTemplatePolicy;
use App\Modules\Student\Policies\GuardianPolicy;
use App\Modules\Student\Policies\SessionRolloverPolicy;
use App\Modules\Student\Policies\StudentImportBatchPolicy;
use App\Modules\Student\Policies\StudentPolicy;
use App\Modules\Student\Services\AdmissionsService;
use App\Modules\Student\Services\CertificateGenerationService;
use App\Modules\Student\Services\DocumentVaultService;
use App\Modules\Student\Services\NumberSequenceService;
use App\Modules\Student\Services\SessionRolloverService;
use App\Modules\Student\Services\StudentImportService;
use App\Modules\Student\Services\StudentQueryService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class StudentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DuesClearanceCheckerInterface::class, NullDuesClearanceChecker::class);

        $this->app->singleton(NumberSequenceService::class);
        $this->app->singleton(DocumentVaultService::class);
        $this->app->singleton(AdmissionsService::class);
        $this->app->singleton(StudentQueryService::class);
        $this->app->bind(CertificateGenerationService::class);
        $this->app->singleton(StudentImportService::class);
        $this->app->singleton(SessionRolloverService::class);
    }

    public function boot(ApprovalService $approvalService): void
    {
        Gate::policy(AdmissionEnquiry::class, AdmissionEnquiryPolicy::class);
        Gate::policy(AdmissionApplication::class, AdmissionApplicationPolicy::class);
        Gate::policy(Student::class, StudentPolicy::class);
        Gate::policy(Guardian::class, GuardianPolicy::class);
        Gate::policy(CertificateTemplate::class, CertificateTemplatePolicy::class);
        Gate::policy(CertificateIssue::class, CertificateIssuePolicy::class);
        Gate::policy(StudentImportBatch::class, StudentImportBatchPolicy::class);
        Gate::policy(SessionRolloverBatch::class, SessionRolloverPolicy::class);

        $approvalService->registerHandler(
            RequestTransferCertificateAction::ACTION_TYPE,
            IssueTransferCertificateApprovalHandler::class,
        );

        $approvalService->registerHandler(
            RequestCertificateCancellationAction::ACTION_TYPE,
            CancelCertificateApprovalHandler::class,
        );
    }
}

# Indian Education ERP — Module Hierarchy & Boundary Rules

**Document Stage:** Stage 1 (Modular Monolith Architecture Boundaries)  
**Canonical Terminology:** [`docs/00-glossary-and-conventions.md`](00-glossary-and-conventions.md)  
**Authoritative Rules:** [`AGENTS.md`](../AGENTS.md) Rule 2 · [`docs/14-development-roadmap-v1.2.md`](14-development-roadmap-v1.2.md) Section 2

---

## 1. Modular Monolith Principles (Pure PSR-4 `app/Modules/`)

- **Zero Conflicting Module Packages:** The codebase uses pure PSR-4 autoloaded namespaces under `app/Modules/{ModuleName}/` (`App\Modules\{ModuleName}\...`). Third-party packages such as `nwidart/laravel-modules` are prohibited.
- **Standard Module Layout:**
  ```text
  app/Modules/{ModuleName}/
  ├── Actions/          # Transactional single-purpose business commands
  ├── Services/         # Domain logic & cross-module Service contracts (read/write interfaces)
  ├── Models/           # Eloquent models (strictly CentralConnection or TenantConnection)
  ├── Events/           # Past-tense immutable domain events
  ├── Listeners/        # Decoupled side-effect handlers
  ├── Policies/         # Spatie RBAC + campus/section/self authorization policies
  ├── DTOs/             # Typed data contracts crossing module boundaries
  └── Providers/        # {ModuleName}ServiceProvider (registered in bootstrap/providers.php)
  ```
- **Thin Presentation Layers:** Filament v5 Resources (`app/Filament/`) and Livewire v4 PWA components (`app/Livewire/`) **only** handle request validation, UI state, and authorization checks—they must delegate all state transitions, queries exceeding simple display, and ledger writes to Module `Actions` or `Services`.

---

## 2. Cross-Module Communication & Zero-Cross-Table-Mutation Rules

### Rule M1 — Zero Direct Cross-Table Queries or Mutations
- **Hard Boundary:** No module may ever run `DB::table(...)`, raw SQL, or direct Eloquent `Model::query()->update()/delete()` against tables owned by another module.
- Cross-module data lookups must invoke an explicit read-only **Query/Read Service interface** returning typed DTOs or primitive values (e.g., `StudentQueryService::getActiveEnrollmentSummary()`).

### Rule M2 — Synchronous Transactional Consistency (`Service/Action` + `DB::transaction()`)
Use explicit cross-module **Service/Action interfaces** wrapped in `DB::transaction()` **ONLY** when immediate ACID consistency is mandatory across module boundaries:
1. **Admission Confirmation:** `Student\Actions\AdmitStudentAction` creates `Student` + `StudentEnrollment` (`student_enrollments`) and synchronously calls `Academic\Services\SubjectAllocationService` (initial `SubjectEnrollment`s) and `Finance\Services\FeeObligationService` (`FeeInvoice` + `ledger_transactions`/`ledger_entries`) inside one `DB::transaction()`.
2. **Mid-Session TC & Clearance:** `Student\Actions\IssueTransferCertificateAction` calls `Finance\Services\DuesClearanceService::verifyOrSettleForTc()` inside `DB::transaction()` before transitioning to `Transferred` and generating the TC record.
3. **Configurable Session Rollover:** `Student\Actions\ExecuteSessionRolloverAction` coordinates `Academic\Services\SessionRolloverService` (target session/units) and `Finance\Services\ArrearCarryForwardService` (opening arrear invoices) inside transactional chunks.
4. **Maker-Checker Approval Execution:** `IAM\Actions\ApproveRequestAction` updates `ApprovalRequest` status, writes `AuditLog`, and synchronously triggers the target module's registered execution handler (`Finance`, `Examination`, `TimetableAttendance`, or `Student`) inside one `DB::transaction()`.

### Rule M3 — Asynchronous Side Effects & Notifications (`Laravel Events & Listeners`)
Use **Laravel Events & Listeners** strictly for decoupled side effects, notifications, and asynchronous processing:
- `StudentAdmitted`, `AttendanceAbsenteeDetected`, `OfflineAttendanceBatchSynced`, `StaffLeaveApproved`, `FeeReceiptPosted`, `ChequeBounced`, `HomeworkAssigned`, `ExamResultsPublished`, `CircularPublished`, `SensitivePiiRevealed` → consumed by `Communication` listeners (consent-aware Push → WhatsApp → DLT SMS) and `IAM` audit listeners.

---

## 3. Complete 15-Module Hierarchy & Ownership Matrix

| # | PSR-4 Module (`app/Modules/`) | Roadmap Domain | Release / Stage | DB Scope | Owned Tables / Core Domain Entities | Public Contracts (Services / Events) |
| :-: | :--- | :--- | :--- | :--- | :--- | :--- |
| **1** | **`Platform`** | Platform Administration | R0 / R4 (Stages 4, 5, 16) | **Central** + Tenant | **Central:** `tenants`, `domains`, `organisations`, `subscription_plans`, `tenant_subscriptions`, `tenant_feature_flags`, `tenant_webhook_routes`, `tenant_migration_runs`, `central_message_credit_allocations` · **Tenant:** `institutions`, `campuses`, `tenant_settings` | `FeatureFlagService`, `TenantContextService`, `CampusQueryService` · Events: `TenantProvisioned`, `CampusCreated` |
| **2** | **`IAM`** | Identity & Access Management | R0 (Stage 5) | **Central** + Tenant | **Central:** `platform_users`, `platform_roles`, `platform_permissions`, `platform_model_has_roles`, `platform_role_has_permissions`, `platform_audit_logs` · **Tenant:** `users`, `personal_access_tokens`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `approval_requests`, `audit_logs`, `parental_consents` | `ApprovalEngineService`, `AuditLoggerService`, `ConsentVerificationService`, `PiiRevealService` · Events: `ApprovalDecided`, `SensitivePiiRevealed` |
| **3** | **`Student`** | Admission & Student Management | R1 (Stage 7) | Tenant | `admission_enquiries`, `admission_applications`, `students`, `student_enrollments`, `guardians`, `guardian_student`, `student_documents`, `certificate_templates`, `certificate_issues`, `session_rollover_batches` | `StudentQueryService`, `AdmitStudentAction`, `IssueTransferCertificateAction`, `ExecuteSessionRolloverAction` · Events: `StudentAdmitted`, `StudentTransferred`, `CertificateIssued` |
| **4** | **`Staff`** | Staff & Faculty Management | R1 (Stage 7) | Tenant | `staff_members`, `staff_departments`, `staff_qualifications`, `staff_subject_allocations` | `StaffQueryService`, `StaffAllocationService` · Events: `StaffOnboarded`, `StaffAllocationUpdated` |
| **5** | **`Academic`** | Academic Management | R1 (Stage 6) | Tenant | `academic_sessions`, `terms`, `boards`, `academic_units`, `sections`, `subjects`, `subject_groups`, `subject_group_items`, `subject_enrollments`, `grading_scales`, `grading_scale_bands`, `promotion_rules`, `academic_calendar_events`, `academic_period_locks` | `AcademicSessionService`, `AcademicCalendarService`, `SubjectEnrollmentService`, `GradingScaleService`, `AcademicLockService` · Events: `AcademicSessionLocked`, `CalendarEventPublished` |
| **6** | **`TimetableAttendance`** | Timetable & Attendance | R1 (Stage 8) | Tenant | `timetable_slots`, `substitution_assignments`, `attendance_sessions`, `attendance_records`, `offline_sync_batches`, `staff_attendance_records`, `staff_leave_requests` | `SubstituteAllocatorService`, `SyncOfflineAttendanceAction`, `PostLockAttendanceAction` · Events: `AttendanceAbsenteeDetected`, `StaffLeaveApproved`, `SubstitutionAssigned` |
| **7** | **`Finance`** | Fees & Finance | R1 (Stage 9) | Tenant | `fee_heads`, `fee_structures`, `fee_installments`, `fee_invoices`, `fee_invoice_items`, `fee_receipts`, `fee_receipt_allocations`, `ledger_accounts`, `ledger_transactions`, `ledger_entries`, `concession_requests`, `credit_notes`, `reversal_entries`, `payment_transactions`, `payment_transaction_allocations`, `reconciliation_exceptions`, `counter_closing_reports`, `financial_period_locks` | `FeeObligationService`, `DuesClearanceService`, `ArrearCarryForwardService`, `PostSiblingCheckoutAction`, `ReverseReceiptAction`, `ReconciliationService` · Events: `FeeReceiptPosted`, `ChequeBounced`, `ReconciliationExceptionOpened` |
| **8** | **`LMS`** | Learning Management | R1 (Stage 10) | Tenant | `homework_assignments`, `homework_submissions`, `study_materials` | `HomeworkQueryService` · Events: `HomeworkAssigned`, `HomeworkSubmitted` |
| **9** | **`Examination`** | Examination & Results | R1 (Stage 11) | Tenant | `exams`, `exam_schedules`, `marks_entries`, `marks_modification_requests`, `report_card_batches`, `student_report_cards` | `ExamResultService`, `ApplyMarksModificationAction`, `DispatchReportCardBatchAction` · Events: `ExamResultsPublished`, `MarksModificationApproved` |
| **10** | **`Communication`** | Communication & Calendar | R1 / R4 (Stages 12, 16) | Tenant (+ Central credit sync) | `circulars`, `ptm_schedules`, `message_dispatches`, `message_credit_ledgers` *(Stage 12 cap; Stage 16 GST wallet; consumes `AcademicCalendarService`)* | `NotificationRouterService` (`Push → WhatsApp → DLT SMS`), `MessageCreditGuardService` · Events: `CircularPublished`, `MessageCreditExhausted` |
| **11** | **`Library`** | Library Management | R2 (Stage 13) | Tenant | `library_books`, `library_copies`, `library_issues`, `library_fines` | `LibraryClearanceHookService` · Events: `LibraryFineAssessed` |
| **12** | **`TransportHostel`** | Transport & Hostel | R2 (Stage 13) | Tenant | `vehicles`, `routes`, `stops`, `student_transport_allocations`, `hostels`, `hostel_rooms`, `hostel_allocations` | `TransportFeeSyncService`, `HostelClearanceHookService` · Events: `TransportAssigned` |
| **13** | **`HRPayrollInventory`** | HR, Payroll & Inventory | R2 (Stage 13) | Tenant | `payroll_runs`, `payslips`, `vendors`, `inventory_items`, `stock_movements`, `assets` | `PayrollLedgerExportService`, `InventoryService` · Events: `PayslipGenerated` |
| **14** | **`College`** | College & University Management | R3 (Stage 14) | Tenant | `faculties`, `departments`, `programmes`, `semester_registrations`, `gpa_records`, `internships`, `placements` | `SemesterRegistrationService`, `SgpaCgpaService`, `TranscriptService` · Events: `SemesterRegistered` |
| **15** | **`ComplianceAnalytics`** | Analytics, Compliance & AI Add-ons | R2 / R4 (Stages 13, 15) | Tenant | `compliance_health_snapshots`, `udise_aishe_exports`, `dpdp_data_principal_requests`, `retention_policies`, `ai_assistant_logs` | `ComplianceReadinessService`, `DpdpErasureService`, `AiCopilotService` · Events: `DataPrincipalRequestReceived` |

---

## 4. Acyclic Dependency Direction Diagram

Core foundation modules sit at the bottom; operational modules never create circular dependencies:

```mermaid
flowchart TD
    Platform["Platform (Central + Campus + Flags)"]
    IAM["IAM (Users, RBAC, Maker-Checker, AuditLog, Consents)"]
    Academic["Academic (Sessions, Terms, Units, SubjectEnrollments, Calendar, GradingScales)"]
    Staff["Staff (StaffMembers, Allocations)"]
    Student["Student (Admissions, SR, Guardians, Certificates, Rollover)"]
    Finance["Finance (Immutable Double-Entry Ledger, Reconciliation, Tally)"]
    Timetable["TimetableAttendance (Timetable, Substitute, Offline PWA)"]
    LMS["LMS (Homework, Submissions)"]
    Exam["Examination (Exams, Marks, Batch PDF Report Cards)"]
    Comms["Communication (Circulars, PTM, Push/WA/DLT SMS, Credit Guard)"]

    IAM --> Platform
    Academic --> Platform
    Staff --> Platform
    Staff --> IAM
    Student --> Academic
    Student --> IAM
    Student --> Finance
    Timetable --> Academic
    Timetable --> Staff
    Timetable --> Student
    Finance --> Student
    Finance --> Academic
    Finance --> IAM
    LMS --> Academic
    LMS --> Staff
    LMS --> Student
    Exam --> Academic
    Exam --> Student
    Exam --> IAM
    Comms -. "Event Listeners + ConsentService" .-> IAM
    Comms -. "Event Listeners + AcademicCalendarService" .-> Academic
    Comms -. "Event Listeners" .-> Student
    Comms -. "Event Listeners" .-> Finance
    Comms -. "Event Listeners" .-> Timetable
    Comms -. "Event Listeners" .-> Exam
```
*(Note: Dotted lines indicate decoupled Laravel Event/Listener subscriptions; solid arrows indicate allowed read-only Query Services or transactional Service/Action interfaces. Where `Student` calls `Finance` for initial admission invoices / TC clearance and `Finance` reads `StudentQueryService` for student/guardian metadata, dependencies stay strictly separated via explicit interface contracts to avoid runtime cycles.)*

# Indian Education ERP — Canonical Glossary & Engineering Conventions

**Document Stage:** Stage 0 (Naming Lock & Conventions)  
**Authority:** Enforced across all PRDs, schemas, Eloquent models, Filament UI labels, REST APIs, and events per [`AGENTS.md`](../AGENTS.md) Section 5.  
**Rule:** Never invent synonyms for canonical domain terms (e.g., do not substitute `SchoolYear` for `AcademicSession`, `Branch` for `Campus`, or `Parent` for `Guardian` in database/API identifiers).

---

## 1. Canonical Domain Glossary

### 1.1 Platform, Tenancy & Institutional Hierarchy

| Canonical Term | DB Table (`snake_case`) | Eloquent Model (`PascalCase`) | Scope | Canonical Definition & Disallowed Synonyms |
| :--- | :--- | :--- | :--- | :--- |
| **Tenant** | `tenants` | `Tenant` | Central DB | Isolated institutional subscription/deployment unit mapped to exactly one dedicated Tenant DB. *(Do not use `Account`, `Client`, or `Workspace`.)* |
| **Organisation** | `organisations` | `Organisation` | Central DB | Parent educational trust, society, or group that may own one or more `Tenant` / `Institution` entities. *(Use British/Indian spelling `Organisation`, never `Organization`.)* |
| **Institution** | `institutions` | `Institution` | Tenant DB | Legal school or college entity operating within a `Tenant DB`. Holds board affiliations, registration numbers, and institution-level defaults. |
| **Campus** | `campuses` | `Campus` | Tenant DB | Physical site/branch inside an `Institution` (e.g., Main Campus, Primary Wing Campus). Operational tables scope data via `campus_id`. *(Never use `Branch`, `Location`, or `Center`.)* |
| **SubscriptionPlan / TenantSubscription / TenantFeatureFlag** | `subscription_plans`, `tenant_subscriptions`, `tenant_feature_flags` | `SubscriptionPlan`, `TenantSubscription`, `TenantFeatureFlag` | Central DB | Commercial SaaS plan tiers (`*_paisa`), active subscription states, and per-tenant module feature toggles. |
| **TenantWebhookRoute** | `tenant_webhook_routes` | `TenantWebhookRoute` | Central DB | Central lookup & encrypted HMAC secret store mapping incoming payment/WhatsApp/SMS webhooks to `tenant_id` prior to Tenant DB writes. |
| **TenantMigrationRun** | `tenant_migration_runs` | `TenantMigrationRun` | Central DB | Checkpoint & failure-isolation record for the Resumable Tenant-wise Migration Runner. |

### 1.2 Academic Structure & Configuration

| Canonical Term | DB Table | Eloquent Model | Scope | Canonical Definition & Disallowed Synonyms |
| :--- | :--- | :--- | :--- | :--- |
| **AcademicSession** | `academic_sessions` | `AcademicSession` | Tenant DB | Configurable instructional year with explicit `starts_on` and `ends_on` dates (supports April–March, June–May, or custom institutional calendars). *(Never use `AcademicYear`, `SessionYear`, or `BatchYear`.)* |
| **Term** | `terms` | `Term` | Tenant DB | Configurable subdivision within an `AcademicSession` (e.g., Term 1/Term 2, Quarter 1–4, or future College Semester 1/2). |
| **Board** | `boards` | `Board` | Tenant DB | Affiliation and assessment authority (e.g., CBSE, ICSE, State Board, or future University/Autonomous body). |
| **AcademicUnit** | `academic_units` | `AcademicUnit` | Tenant DB | Generic instructional level/stage abstraction. Represents a School **Class** (Nursery–Class 12) in Release 1 and a College **Programme / Semester Level** in Release 3. |
| **Class** *(School Alias)* | `academic_units` (`unit_type = 'class'`) | `AcademicUnit` | Tenant DB / UI | School-facing UI label for `AcademicUnit` (e.g., `Class 10`). Code, APIs, and schemas reference `AcademicUnit` (`academic_unit_id`); School UI displays **Class**. *(Do not use `Standard` or `GradeLevel` in code.)* |
| **Section** | `sections` | `Section` | Tenant DB | Instructional cohort/division inside an `AcademicUnit` and `Campus` (e.g., `Section A`, `Section B`; future College alias: **Batch**). |
| **Subject** | `subjects` | `Subject` | Tenant DB | Instructional discipline (e.g., Mathematics, Hindi, Physics) with optional code, theory/practical flags, and future credit metadata. |
| **SubjectGroup** | `subject_groups` | `SubjectGroup` | Tenant DB | Reusable bundle of subjects (e.g., Class 11 Science PCM, Class 10 Core, or NEP Elective Basket). |
| **SubjectEnrollment** | `subject_enrollments` | `SubjectEnrollment` | Tenant DB | Student-level subject mapping linked via `student_enrollment_id` (+ optional `Term`). Supports Class 11–12 streams/electives in Release 1 and NEP 2020 / CBCS courses in Release 3. |
| **PromotionRule / AcademicPeriodLock** | `promotion_rules`, `academic_period_locks` | `PromotionRule`, `AcademicPeriodLock` | Tenant DB | Configurable promotion thresholds (`DECIMAL(5,2)`) and session/term academic edit locks. |
| **AcademicCalendarEvent** | `academic_calendar_events` | `AcademicCalendarEvent` | Tenant DB | Scheduled holiday, exam window, PTM, or institutional event scoped to `AcademicSession` and optional `Campus`. |

### 1.3 People, Students, Guardians & Staff

| Canonical Term | DB Table | Eloquent Model | Scope | Canonical Definition & Disallowed Synonyms |
| :--- | :--- | :--- | :--- | :--- |
| **PlatformUser** | `platform_users` | `PlatformUser` | Central DB | Central control-plane operator (`Super Admin`) authenticated strictly under the `platform` guard. |
| **User** | `users` (+ `personal_access_tokens`) | `User` | Tenant DB | Tenant authenticated identity (`web` and `sanctum` guards) capable of holding one or more RBAC `Role`s. |
| **Role / Permission** | `roles`, `permissions` *(+ `platform_*`)* | Spatie RBAC Models | Central / Tenant | Authorization entities managed via `spatie/laravel-permission`, strictly isolated between Central and Tenant DBs. |
| **AdmissionEnquiry** | `admission_enquiries` | `AdmissionEnquiry` | Tenant DB | Pre-application prospective student lead. |
| **AdmissionApplication** | `admission_applications` | `AdmissionApplication` | Tenant DB | Formal admission submission undergoing document verification and approval. |
| **Student** | `students` | `Student` | Tenant DB | Core learner profile holding identity metadata, `AdmissionNumber`, `ScholarRegisterNumber`, lifecycle state, and encrypted identifiers. *(Never use `Pupil` or `Learner` in code/DB.)* |
| **StudentEnrollment** | `student_enrollments` | `StudentEnrollment` | Tenant DB | Session-bound placement linking a `Student` to a `Campus`, `AcademicSession`, `AcademicUnit` (Class), `Section`, `roll_number`, and `enrollment_status` (`UNIQUE(student_id, academic_session_id)`), preserving historical records across Session Rollover. *(Replaces generic `enrollments` to distinguish clearly from `subject_enrollments`.)* |
| **Guardian** | `guardians` (+ `guardian_student`) | `Guardian` | Tenant DB | Authorized parent or legal guardian linked to one or more `Student`s (enabling sibling grouping and multi-child checkout). **Always `Guardian` (`guardians`) in DB/API/models; UI label is `Parent / Guardian`.** *(Never create a `parents` table.)* |
| **StaffMember** | `staff_members` | `StaffMember` | Tenant DB | Institutional employee (Teaching or Non-Teaching). Holds designation, department, qualifications, and encrypted PAN/bank/salary fields. *(Never use `Employee` as the primary model name in Release 1.)* |
| **AdmissionNumber** | `students.admission_number` | `Student` attribute | Tenant DB | Institution-unique enrollment code assigned upon admission confirmation (UI label: `Admission No.`). |
| **ScholarRegisterNumber** | `students.sr_number` | `Student` attribute | Tenant DB | Permanent statutory Scholar Register identifier required for Indian school compliance and Transfer Certificates (UI label: `SR No.`). |
| **APAARId** | `students.apaar_id` + `apaar_id_hash` | `Student` attribute | Tenant DB | Encrypted 12-digit Academic Bank / APAAR ID paired with an HMAC-SHA256 blind index (`apaar_id_hash`) and verification flag (`apaar_verified_at`). **Replaces raw Aadhaar storage.** |
| **UdisePen** | `students.udise_pen` + `udise_pen_verified_at` | `Student` attribute | Tenant DB | UDISE+ Permanent Education Number used for statutory K–12 reporting. |

### 1.4 Timetable & Attendance

| Canonical Term | DB Table | Eloquent Model | Scope | Canonical Definition & Disallowed Synonyms |
| :--- | :--- | :--- | :--- | :--- |
| **TimetableSlot** | `timetable_slots` | `TimetableSlot` | Tenant DB | Scheduled instructional period binding `Campus`, `AcademicSession`, `Section`, `Subject`, `StaffMember`, day of week, and start/end time. |
| **SubstitutionAssignment** | `substitution_assignments` | `SubstitutionAssignment` | Tenant DB | Temporary cover assignment mapping an available `StaffMember` to a `TimetableSlot` on a specific date when the primary teacher is on leave. |
| **AttendanceSession** | `attendance_sessions` | `AttendanceSession` | Tenant DB | Attendance register header for a `Campus`, `Section`, date, and mode (`daily` or `period` with `timetable_slot_id`) tracking lock status. |
| **AttendanceRecord** | `attendance_records` | `AttendanceRecord` | Tenant DB | Individual student mark (`present`, `absent`, `late`, `half_day`, `excused`) within an `AttendanceSession`. |
| **OfflineSyncBatch** | `offline_sync_batches` | `OfflineSyncBatch` | Tenant DB | Idempotent sync log keyed by client-generated UUID `client_sync_id` tracking accepted vs. Server-Wins rejected offline attendance submissions. |

### 1.5 Fees, Double-Entry Ledger & Reconciliation

| Canonical Term | DB Table | Eloquent Model | Scope | Canonical Definition & Disallowed Synonyms |
| :--- | :--- | :--- | :--- | :--- |
| **FeeHead** | `fee_heads` | `FeeHead` | Tenant DB | Ledger classification of fee component (e.g., Tuition Fee, Admission Fee, Lab Fee, Transport Fee, Late Fee, Security Deposit). |
| **FeeStructure** | `fee_structures` | `FeeStructure` | Tenant DB | Fee schedule per `AcademicSession`, `Campus`, `AcademicUnit`, and `FeeHead` with all amounts in `BIGINT` `*_paisa`. |
| **FeeInstallment** | `fee_installments` | `FeeInstallment` | Tenant DB | Scheduled due installment with `due_on` date and `amount_paisa`. |
| **FeeInvoice / FeeInvoiceItem** | `fee_invoices`, `fee_invoice_items` | `FeeInvoice`, `FeeInvoiceItem` | Tenant DB | Generated financial obligation and line-item `FeeHead` breakdown for a `Student` / `StudentEnrollment` (supports pro-rata mid-session calculation and arrear carry-forward). |
| **FeeReceipt / FeeReceiptAllocation** | `fee_receipts`, `fee_receipt_allocations` | `FeeReceipt`, `FeeReceiptAllocation` | Tenant DB | 100% append-only acknowledgement of payment received and invoice allocation. **Never updated or deleted once posted; reversal state derives from `reversal_entries`.** |
| **LedgerAccount** | `ledger_accounts` | `LedgerAccount` | Tenant DB | Chart-of-accounts node (`asset`, `liability`, `income`, `expense`, `student_receivable`) supporting double-entry posting and Tally export mapping. |
| **LedgerTransaction** | `ledger_transactions` | `LedgerTransaction` | Tenant DB | Append-only parent journal header grouping balanced `LedgerEntry` legs (`reference_type`, `reference_id`, `posted_at`, `created_by`). |
| **LedgerEntry** | `ledger_entries` | `LedgerEntry` | Tenant DB | Append-only single-sided double-entry leg (`debit_paisa` XOR `credit_paisa` > 0) under a `LedgerTransaction` where `SUM(debit_paisa) === SUM(credit_paisa)`. |
| **ConcessionRequest** | `concession_requests` | `ConcessionRequest` | Tenant DB | Maker-Checker request for fee discount/scholarship/waiver (`amount_paisa` or `percentage` `DECIMAL(5,2)`). |
| **CreditNote / ReversalEntry** | `credit_notes`, `reversal_entries` | `CreditNote`, `ReversalEntry` | Tenant DB | Maker-Checker approved offsetting entries correcting posted invoices/receipts or cheque bounces without mutating original records. |
| **PaymentTransaction / PaymentTransactionAllocation** | `payment_transactions`, `payment_transaction_allocations` | `PaymentTransaction`, `PaymentTransactionAllocation` | Tenant DB | Gateway/UPI/Virtual-Account transaction record holding `idempotency_key`, gateway order/payment IDs, `amount_paisa`, status, and sibling multi-child invoice split lines. |
| **ReconciliationException** | `reconciliation_exceptions` | `ReconciliationException` | Tenant DB | Surfaced mismatch queue item (timeout, duplicate payment, overpayment, webhook mismatch, unallocated bank credit) awaiting resolution. |
| **CounterClosingReport** | `counter_closing_reports` | `CounterClosingReport` | Tenant DB | Daily cash/UPI/cheque reconciliation summary per cashier and `Campus`. |
| **FinancialPeriodLock** | `financial_period_locks` | `FinancialPeriodLock` | Tenant DB | Immutable lock date/session preventing backdated ledger postings without Maker-Checker Principal unlock. |

### 1.6 Examinations, LMS, Communication & Governance

| Canonical Term | DB Table | Eloquent Model | Scope | Canonical Definition & Disallowed Synonyms |
| :--- | :--- | :--- | :--- | :--- |
| **GradingScale / GradingScaleBand** | `grading_scales`, `grading_scale_bands` | `GradingScale`, `GradingScaleBand` | Tenant DB | Formula/band-driven board grading definition (`DECIMAL(5,2)` percentage/grade-point ranges for CBSE, ICSE, State Board, and future SGPA/CGPA). |
| **Exam / ExamSchedule** | `exams`, `exam_schedules` | `Exam`, `ExamSchedule` | Tenant DB | Assessment definition (`Term` scoped) and per-subject date, `max_marks` (`DECIMAL(5,2)`), and `pass_marks` (`DECIMAL(5,2)`). |
| **MarksEntry** | `marks_entries` | `MarksEntry` | Tenant DB | Student subject score (`marks_obtained` `DECIMAL(5,2)`, absence flag, verification lock status). |
| **MarksModificationRequest** | `marks_modification_requests` | `MarksModificationRequest` | Tenant DB | Maker-Checker request for post-lock marks correction, grace marks, or re-evaluation updates. |
| **ReportCardBatch / StudentReportCard** | `report_card_batches`, `student_report_cards` | `ReportCardBatch`, `StudentReportCard` | Tenant DB | Chunked `Bus::batch` job tracker and versioned pre-generated bilingual PDF records (`s3_path`, `stale_regeneration_required`). |
| **HomeworkAssignment / HomeworkSubmission** | `homework_assignments`, `homework_submissions` | `HomeworkAssignment`, `HomeworkSubmission` | Tenant DB | Teacher-assigned coursework with signed S3 attachments and student submission/review workflow. |
| **CertificateTemplate / CertificateIssue** | `certificate_templates`, `certificate_issues` | `CertificateTemplate`, `CertificateIssue` | Tenant DB | Placeholder-driven templates and issued certificate ledger (TC, Bonafide, Character) with serial numbers and verification metadata. |
| **ApprovalRequest** | `approval_requests` | `ApprovalRequest` | Tenant DB | Reusable polymorphic Maker-Checker request (`maker_user_id`, `checker_user_id`, `status`, `payload_json`, `maker_reason`, `checker_reason`). |
| **AuditLog / PlatformAuditLog** | `audit_logs`, `platform_audit_logs` | `AuditLog`, `PlatformAuditLog` | Tenant / Central | Append-only, SHA-256 hash-chained logs (`previous_hash`, `row_hash`) capturing approvals, financial reversals, marks edits, role changes, break-glass actions, and PII "View Full" reveals. |
| **ConsentRecord** | `parental_consents` | `ConsentRecord` | Tenant DB | Versioned guardian/data-principal consent record governing communication channels and DPDP Act 2023 processing purposes. |
| **MessageDispatch** | `message_dispatches` | `MessageDispatch` | Tenant DB | Per-recipient notification attempt log tracking channel (`push`, `whatsapp`, `dlt_sms`), template ID, delivery status, and fallback transitions. |
| **MessageCreditLedger** | `message_credit_ledgers` | `MessageCreditLedger` | Central / Tenant | Institution message credit balance and debit ledger (Stage 12 hard sending cap; expanded to GST wallet in Stage 16). |

---

## 2. Locked Engineering & Naming Conventions

### 2.1 Monetary & Numeric Storage Rules (Strictly Locked)
- **Unencrypted Monetary Values — `BIGINT` in Paisa (`*_paisa`) ONLY:**
  - Every unencrypted monetary column across fees, invoices, receipts, double-entry `ledger_entries`, concessions, credit notes, reversals, refunds, late fines, security deposits, counter closings, and subscription plan pricing **MUST** be stored as signed `BIGINT` representing **paisa** (1 INR = 100 paisa, e.g., ₹1,250.50 = `125050`).
  - Column naming suffix: **`*_paisa`** (e.g., `amount_paisa`, `debit_paisa`, `credit_paisa`, `paid_paisa`, `balance_paisa`, `waiver_paisa`, `refund_paisa`).
  - **NEVER** use `FLOAT`, `DOUBLE`, or `DECIMAL` for currency amounts. Convert paisa to formatted rupees (`₹1,250.50` / Indian grouping `1,00,000.00`) strictly at the presentation/export boundary using a dedicated Money value object/formatter.
- **Encrypted Monetary PII — `TEXT` via `EncryptedPaisaCast` ONLY:**
  - Because Laravel `encrypted` casts output ciphertext strings, encrypted monetary PII (e.g., `staff_members.encrypted_base_salary_paisa`, `encrypted_allowances_paisa`, `encrypted_gross_salary_paisa`) **MUST** use **`TEXT` columns** backed by a custom integer-paisa encrypted cast (`EncryptedPaisaCast`) — **NEVER `BIGINT`**.
- **Non-Monetary Decimals — `DECIMAL(5,2)` ONLY:**
  - Reserve `DECIMAL(5,2)` strictly for non-monetary fractional quantities: exam marks (`max_marks`, `pass_marks`, `marks_obtained`), percentage thresholds (`percentage`), attendance rates (`attendance_percentage`), and future college academic credits (`credit_hours`, `grade_point`, `sgpa`, `cgpa`).

### 2.2 Database Tables, Columns & Tenancy Rules
- **Table Names:** Lowercase `snake_case`, plural nouns (`students`, `fee_invoices`, `ledger_entries`). Pivot tables use alphabetical singular nouns (`guardian_student`, `role_user`).
- **Strict Tenant Isolation:**
  - Central tables reside exclusively in the Central Control DB (models use `CentralConnection`).
  - Operational tables reside exclusively in each institution's Tenant DB (models use `TenantConnection`).
  - **NEVER** include a `tenant_id` column inside Tenant DB tables.
  - Operational tables inside Tenant DBs include `campus_id` (indexed FK to `campuses.id`) wherever data is campus-scoped.
- **Encrypted PII & Blind Indexes:**
  - Encrypted fields (`apaar_id`, `pan_number`, `bank_account_number`, `ifsc_code`, salary amounts) use Laravel `encrypted` casts backed by `TEXT` columns.
  - Searchable or unique encrypted columns **MUST** pair with a `CHAR(64)` deterministic **HMAC-SHA256 blind index** column named `{column}_hash` (e.g., `apaar_id_hash`, `pan_number_hash`) computed with a dedicated application/tenant-scoped pepper.
- **Prohibited Columns:** Zero raw Aadhaar columns (`aadhaar_number`, `aadhar_no`, `uidai_number`, etc.) anywhere in any database, payload, or log.
- **Idempotency & Sync Keys:** Offline sync batches use `client_sync_id CHAR(36)` (UUID v4); payment webhooks and checkout attempts use `idempotency_key VARCHAR(128)` with unique constraints.
- **Timestamps & Dates:** Use `TIMESTAMP` stored in UTC (`created_at`, `updated_at`, `deleted_at`, `verified_at`, `locked_at`) and `DATE` for calendar dates (`starts_on`, `ends_on`, `due_on`, `attendance_date`). Suffix conventions: `*_at` for UTC timestamps, `*_on` for calendar dates, `is_*` or `has_*` for booleans.

### 2.3 Modular Monolith PHP & Laravel Conventions
- **PSR-4 Namespace Root:** `App\Modules\{ModuleName}\...` under `app/Modules/{ModuleName}/`.
- **Standard Module Subdirectories:**
  - `Actions/` — Single-purpose imperative business operations (`AdmitStudentAction`, `PostFeeReceiptAction`, `ReverseReceiptAction`).
  - `Services/` — Reusable domain services and cross-module interfaces (`DuesClearanceService`, `SubstituteAllocatorService`).
  - `Models/` — Eloquent models explicitly implementing `CentralConnection` or `TenantConnection`.
  - `Events/` & `Listeners/` — Past-tense immutable domain events (`StudentAdmitted`, `FeeReceiptPosted`, `MarksLocked`) and queued/sync listeners.
  - `Policies/` — Spatie-backed authorization policies including campus/section/self scoping.
  - `DTOs/` — Strongly typed readonly Data Transfer Objects crossing module boundaries.
  - `Providers/` — `{ModuleName}ServiceProvider` registering bindings, policies, and listeners.
- **Thin UI Layers:** Filament Resources (`app/Filament/{Panel}/Resources/...`) and Livewire PWA components (`app/Livewire/...`) never embed business logic, raw ledger SQL, or cross-module mutations; they validate input and invoke Module Actions/Services.

### 2.4 REST API & JSON Payload Conventions
- **Field Casing:** `snake_case` across all JSON request/response payloads (`student_id`, `campus_id`, `amount_paisa`, `client_sync_id`).
- **Money in APIs:** Always serialize monetary values as integer `*_paisa` (plus optional read-only display string `amount_formatted` when helpful for UI clients, never as the source of truth).
- **Timestamps in APIs:** ISO-8601 UTC (`2026-04-15T09:30:00Z`) for timestamps; `YYYY-MM-DD` for calendar dates.
- **Idempotency Header:** Mutating payment and sync endpoints accept/require `Idempotency-Key` header or explicit `client_sync_id` / `idempotency_key` body field.
- **Zero PII in Error Payloads & Logs:** Validation/error responses and exception logs must never echo raw phone numbers, emails, addresses, tokens, `apaar_id`, `pan_number`, or bank details.

### 2.5 UI & Localization Conventions (English + Hindi)
- **Display Labels:** Indian institutional terminology (`Admission No.`, `SR No.`, `Class`, `Section`, `Parent / Guardian`, `TC / Bonafide / Character Certificate`).
- **Numbering & Currency Display:** Indian numbering system (`₹1,25,000.00`) and `IST (Asia/Kolkata)` time display for institutional users.
- **Sensitive Field Masking:** Sensitive PII (`apaar_id`, `pan_number`, bank accounts, salary, and optionally masked guardian contact details per role) renders masked by default (e.g., `XXXX-XXXX-4821`), revealing full text only via an explicit, role-authorized **"View Full"** action written to `audit_logs`.

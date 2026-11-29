# Indian Education ERP — Database ERD & MySQL 8.4 LTS Schema Dictionary

**Document Stage:** Stage 2 (Critical Schema & Data Integrity Gate)  
**Target Engine:** MySQL 8.4 LTS (`utf8mb4` / `utf8mb4_unicode_ci`, `InnoDB`)  
**Canonical Conventions:** [`docs/00-glossary-and-conventions.md`](00-glossary-and-conventions.md) · [`docs/03-college-prd.md`](03-college-prd.md)

---

## 1. Non-Negotiable Schema Invariants

1. **Strict Connection Separation:**
   - **Central Control Database (`CentralConnection`):** Platform governance, tenant registry, billing/plans, feature flags, webhook routing, and migration runner checkpoints.
   - **Tenant Institution Database (`TenantConnection`):** Isolated institutional data. **ZERO `tenant_id` columns inside Tenant DB tables.** Multi-campus operational tables include `campus_id` referencing `campuses.id`.
2. **Strict Monetary vs. Decimal Column Types:**
   - **Unencrypted Money (`BIGINT` `*_paisa` ONLY):** Every fee, invoice, receipt, payment, credit note, reversal, counter closing, and double-entry ledger amount uses signed **`BIGINT`** in paisa (1 INR = 100 paisa). **Zero `FLOAT`, `DOUBLE`, or `DECIMAL` columns for currency.**
   - **Encrypted Monetary PII (`TEXT` ONLY):** Laravel `encrypted` casts emit ciphertext strings and cannot fit into `BIGINT`. Encrypted staff salary fields (`encrypted_base_salary_paisa`, `encrypted_allowances_paisa`, `encrypted_gross_salary_paisa`) **MUST** use **`TEXT`** columns backed by a custom integer-paisa encrypted cast (`EncryptedPaisaCast`).
   - **Non-Monetary Decimals (`DECIMAL(5,2)` ONLY):** Marks, percentages, attendance rates, and future academic credits (`credit_hours`, `grade_point`).
3. **Zero Raw Aadhaar:** Raw 12-digit Aadhaar columns (`aadhaar_number`, etc.) are prohibited platform-wide. Use encrypted `apaar_id` (`TEXT`) + deterministic HMAC-SHA256 `apaar_id_hash` (`CHAR(64)`) + `udise_pen`.
4. **Session-Bound Historical Integrity:** `student_enrollments` preserves year-over-year `AcademicSession`/`Campus`/`AcademicUnit`/`Section`/`roll_number` history so Session Rollover never overwrites past attendance, fees, or report cards.
5. **Append-Only Ledger & Audit Integrity:** `ledger_transactions`, `ledger_entries`, `fee_receipts`, and `audit_logs` have no `updated_at` or `deleted_at` columns and reject `UPDATE`/`DELETE` mutations.

---

## 2. Central Control Database (`CentralConnection`)

### 2.1 Central ERD

```mermaid
erDiagram
    organisations ||--o{ tenants : owns
    tenants ||--o{ domains : resolves
    tenants ||--o{ tenant_subscriptions : subscribes
    subscription_plans ||--o{ tenant_subscriptions : defines
    tenants ||--o{ tenant_feature_flags : configures
    tenants ||--o{ tenant_webhook_routes : routes
    tenants ||--o{ central_message_credit_allocations : receives
    tenants ||--o{ tenant_migration_runs : tracks
    platform_users ||--o{ platform_audit_logs : records
```

### 2.2 Central Control Tables

| Table Name | Key Columns & MySQL 8.4 Types | Indexes & Constraints | Purpose |
| :--- | :--- | :--- | :--- |
| **`organisations`** | `id` BIGINT PK, `code` VARCHAR(32), `name` VARCHAR(160), `legal_type` ENUM(`trust`,`society`,`company`,`govt`), `contact_email` VARCHAR(160), `is_active` BOOLEAN, timestamps | `UNIQUE(code)` | Multi-institution parent trust/society |
| **`tenants`** | `id` CHAR(36) PK (UUID), `organisation_id` BIGINT FK nullable, `slug` VARCHAR(64), `name` VARCHAR(160), `tenancy_db_name` VARCHAR(100), `tenancy_mode` ENUM(`saas`,`standalone`), `status` ENUM(`provisioning`,`active`,`suspended`,`archived`), `is_demo_sandbox` BOOLEAN, `data` JSON nullable, timestamps | `UNIQUE(slug)`, `UNIQUE(tenancy_db_name)`, `INDEX(organisation_id, status)` | `stancl/tenancy` v3.x tenant registry |
| **`domains`** | `id` BIGINT PK, `tenant_id` CHAR(36) FK, `domain` VARCHAR(255), `is_primary` BOOLEAN, `is_custom_domain` BOOLEAN, timestamps | `UNIQUE(domain)`, `INDEX(tenant_id)` | Subdomain & custom-domain resolver |
| **`subscription_plans`** | `id` BIGINT PK, `code` VARCHAR(40), `name` VARCHAR(100), `billing_cycle` ENUM(`monthly`,`annual`,`custom`), `base_price_paisa` BIGINT, `per_student_paisa` BIGINT, `max_students` INT UNSIGNED, `included_modules_json` JSON, `is_active` BOOLEAN, timestamps | `UNIQUE(code)` | Commercial SaaS plan tiers (`*_paisa`) |
| **`tenant_subscriptions`** | `id` BIGINT PK, `tenant_id` CHAR(36) FK, `subscription_plan_id` BIGINT FK, `starts_on` DATE, `ends_on` DATE, `trial_ends_on` DATE nullable, `status` ENUM(`trial`,`active`,`past_due`,`cancelled`), timestamps | `INDEX(tenant_id, status)` | Active subscription tracking (Stage 16) |
| **`tenant_feature_flags`** | `id` BIGINT PK, `tenant_id` CHAR(36) FK, `module_key` VARCHAR(64), `is_enabled` BOOLEAN, `config_json` JSON nullable, timestamps | `UNIQUE(tenant_id, module_key)` | Per-tenant module & feature toggles |
| **`platform_users`** | `id` BIGINT PK, `name` VARCHAR(120), `email` VARCHAR(160), `password` VARCHAR(255), `two_factor_secret` TEXT nullable, `two_factor_confirmed_at` TIMESTAMP nullable, `is_active` BOOLEAN, timestamps | `UNIQUE(email)` | Central `platform` guard operators (`Super Admin`) |
| **`platform_audit_logs`** | `id` BIGINT PK, `platform_user_id` BIGINT nullable, `target_tenant_id` CHAR(36) nullable, `event_type` VARCHAR(80), `payload_json` JSON, `previous_hash` CHAR(64), `row_hash` CHAR(64), `occurred_at` TIMESTAMP | `UNIQUE(row_hash)`, `INDEX(target_tenant_id, occurred_at)` | Append-only SHA-256 Central + break-glass log |
| **`central_message_credit_allocations`** | `id` BIGINT PK, `tenant_id` CHAR(36) FK, `credits_allocated` BIGINT, `allocation_type` ENUM(`trial`,`manual_grant`,`wallet_topup`), `amount_paisa` BIGINT DEFAULT 0, `allocated_by` BIGINT FK, `created_at` TIMESTAMP | `INDEX(tenant_id, created_at)` | Central audit of Stage 12/16 credit grants |
| **`tenant_webhook_routes`** | `id` BIGINT PK, `tenant_id` CHAR(36) FK, `provider` VARCHAR(40), `external_routing_key` VARCHAR(128), `encrypted_webhook_secret` TEXT, `is_active` BOOLEAN, timestamps | `UNIQUE(provider, external_routing_key)`, `INDEX(tenant_id, provider)` | Central lookup & HMAC secret store for Pattern A/B webhooks |
| **`tenant_migration_runs`** | `id` BIGINT PK, `batch_uuid` CHAR(36), `tenant_id` CHAR(36) FK, `migration_name` VARCHAR(255), `status` ENUM(`pending`,`running`,`completed`,`failed`,`rolled_back`), `attempt_count` TINYINT UNSIGNED, `error_message` TEXT nullable, `started_at` TIMESTAMP nullable, `completed_at` TIMESTAMP nullable | `UNIQUE(batch_uuid, tenant_id, migration_name)`, `INDEX(tenant_id, status)` | Resumable Tenant-wise Migration Runner checkpoints |

*(Plus Central Spatie RBAC tables prefixed `platform_roles`, `platform_permissions`, `platform_model_has_roles`, `platform_role_has_permissions` bound strictly to `CentralConnection`.)*

---

## 3. Tenant Institution Database (`TenantConnection`)

### 3.1 Core Academic, Student & Attendance ERD

```mermaid
erDiagram
    campuses ||--o{ student_enrollments : scopes
    campuses ||--o{ sections : contains
    academic_sessions ||--o{ terms : divides
    academic_sessions ||--o{ student_enrollments : tracks
    academic_units ||--o{ sections : divides
    academic_units ||--o{ student_enrollments : assigns
    sections ||--o{ student_enrollments : groups
    students ||--o{ student_enrollments : enrolls
    student_enrollments ||--o{ subject_enrollments : takes
    subjects ||--o{ subject_enrollments : maps
    guardians ||--o{ guardian_student : links
    students ||--o{ guardian_student : links
    sections ||--o{ attendance_sessions : registers
    attendance_sessions ||--o{ attendance_records : records
    student_enrollments ||--o{ attendance_records : marks
```

### 3.2 Platform, IAM & Governance Tables (Tenant DB)

| Table Name | Owner Module | Key Columns & MySQL 8.4 Types | Indexes & Constraints |
| :--- | :--- | :--- | :--- |
| **`institutions`** | `Platform` | `id` BIGINT PK, `name` VARCHAR(160), `udise_code` VARCHAR(32) nullable, `affiliation_code` VARCHAR(64) nullable, `timezone` VARCHAR(40) DEFAULT `'Asia/Kolkata'`, `default_locale` VARCHAR(10) DEFAULT `'en'`, `logo_s3_path` VARCHAR(255) nullable, timestamps | Single institutional profile row |
| **`campuses`** | `Platform` | `id` BIGINT PK, `institution_id` BIGINT FK, `code` VARCHAR(32), `name` VARCHAR(160), `address` VARCHAR(255) nullable, `is_primary` BOOLEAN, `is_active` BOOLEAN, timestamps | `UNIQUE(code)` |
| **`tenant_settings`** | `Platform` | `id` BIGINT PK, `campus_id` BIGINT FK nullable, `setting_group` VARCHAR(60), `setting_key` VARCHAR(80), `setting_value_json` JSON, `is_encrypted` BOOLEAN DEFAULT FALSE, timestamps | `UNIQUE(campus_id, setting_group, setting_key)` |
| **`users`** | `IAM` | `id` BIGINT PK, `default_campus_id` BIGINT FK nullable, `name` VARCHAR(120), `email` VARCHAR(160) nullable, `phone` VARCHAR(20) nullable, `password` VARCHAR(255), `two_factor_secret` TEXT nullable, `two_factor_confirmed_at` TIMESTAMP nullable, `is_active` BOOLEAN, `last_login_at` TIMESTAMP nullable, timestamps, softDeletes | `UNIQUE(email)`, `UNIQUE(phone)`, `INDEX(default_campus_id)` |
| **`personal_access_tokens`** | `IAM` | Standard Laravel Sanctum columns (`tokenable_type`, `tokenable_id`, `name`, `token` VARCHAR(64), `abilities` TEXT, `expires_at` TIMESTAMP nullable, `last_used_at` TIMESTAMP nullable, timestamps) | `UNIQUE(token)` *(Tenant-isolated Sanctum store)* |
| **Spatie RBAC Tables** | `IAM` | `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` (with optional `campus_id` scoping metadata via policy/pivot) | Standard Spatie unique/composite keys |
| **`approval_requests`** | `IAM` | `id` BIGINT PK, `campus_id` BIGINT FK nullable, `approvable_type` VARCHAR(120), `approvable_id` BIGINT, `action_type` VARCHAR(80), `maker_user_id` BIGINT FK -> `users.id`, `checker_user_id` BIGINT FK nullable -> `users.id`, `status` ENUM(`pending`,`approved`,`rejected`,`cancelled`,`expired`), `payload_json` JSON, `maker_reason` TEXT, `checker_reason` TEXT nullable, `decided_at` TIMESTAMP nullable, `expires_at` TIMESTAMP nullable, timestamps | `INDEX(status, action_type)`, `INDEX(approvable_type, approvable_id)`, `CHECK (checker_user_id IS NULL OR checker_user_id <> maker_user_id)` |
| **`audit_logs`** | `IAM` | `id` BIGINT PK, `campus_id` BIGINT FK nullable, `actor_user_id` BIGINT nullable, `actor_role` VARCHAR(64) nullable, `break_glass_actor_id` BIGINT nullable, `event_type` VARCHAR(80), `auditable_type` VARCHAR(120) nullable, `auditable_id` BIGINT nullable, `payload_json` JSON, `previous_hash` CHAR(64), `row_hash` CHAR(64), `occurred_at` TIMESTAMP | `UNIQUE(row_hash)`, `INDEX(auditable_type, auditable_id)`, `INDEX(occurred_at)` *(Append-only; NO `updated_at`/`deleted_at`)* |
| **`parental_consents`** | `IAM` | `id` BIGINT PK, `guardian_id` BIGINT FK -> `guardians.id`, `student_id` BIGINT FK -> `students.id`, `consent_category` VARCHAR(60), `channel` ENUM(`push`,`whatsapp`,`dlt_sms`,`portal_processing`), `is_granted` BOOLEAN, `purpose_text` VARCHAR(255), `policy_version` VARCHAR(20), `verification_method` VARCHAR(40), `granted_at` TIMESTAMP nullable, `revoked_at` TIMESTAMP nullable, timestamps | `INDEX(guardian_id, student_id, consent_category, channel)` |

### 3.3 Academic Tables (Tenant DB — Stage 6 + Day-1 College Compatibility)

| Table Name | Key Columns & MySQL 8.4 Types | Indexes & Constraints | Purpose |
| :--- | :--- | :--- | :--- |
| **`boards`** | `id` BIGINT PK, `code` VARCHAR(32), `name` VARCHAR(120), `board_type` ENUM(`cbse`,`icse`,`state`,`university`,`autonomous`), `is_active` BOOLEAN, timestamps | `UNIQUE(code)` | Affiliation & board rule anchor |
| **`academic_sessions`** | `id` BIGINT PK, `session_code` VARCHAR(32), `name` VARCHAR(80), `starts_on` DATE, `ends_on` DATE, `is_current` BOOLEAN, `is_locked` BOOLEAN DEFAULT FALSE, `locked_at` TIMESTAMP nullable, timestamps | `UNIQUE(session_code)`, `INDEX(is_current)` | Configurable dates (April–March, June–May, custom) |
| **`terms`** | `id` BIGINT PK, `academic_session_id` BIGINT FK, `name` VARCHAR(80), `term_type` ENUM(`annual`,`term`,`quarter`,`semester`,`trimester`), `display_order` TINYINT UNSIGNED, `starts_on` DATE, `ends_on` DATE, `is_locked` BOOLEAN DEFAULT FALSE, timestamps | `UNIQUE(academic_session_id, display_order)` | Variable `1..N` terms/semesters (Rule C2) |
| **`academic_units`** | `id` BIGINT PK, `board_id` BIGINT FK nullable, `parent_unit_id` BIGINT FK nullable -> `academic_units.id`, `unit_type` ENUM(`class`,`programme`,`diploma`,`certificate`), `code` VARCHAR(32), `name` VARCHAR(100), `display_order` SMALLINT UNSIGNED, `is_terminal` BOOLEAN DEFAULT FALSE, timestamps | `UNIQUE(code)`, `INDEX(unit_type, display_order)` | School **Class** (`unit_type='class'`) & College `Programme` (Rule C3) |
| **`sections`** | `id` BIGINT PK, `campus_id` BIGINT FK, `academic_session_id` BIGINT FK, `academic_unit_id` BIGINT FK, `name` VARCHAR(40), `capacity` SMALLINT UNSIGNED nullable, `class_teacher_staff_id` BIGINT FK nullable, timestamps | `UNIQUE(campus_id, academic_session_id, academic_unit_id, name)` | School `Section` / College `Batch` |
| **`subjects`** | `id` BIGINT PK, `board_id` BIGINT FK nullable, `code` VARCHAR(32), `name` VARCHAR(120), `subject_type` ENUM(`core`,`elective`,`language`,`co_scholastic`,`lab`), `has_theory` BOOLEAN, `has_practical` BOOLEAN, `credit_hours` DECIMAL(5,2) nullable, timestamps | `UNIQUE(code)` | Non-monetary `DECIMAL(5,2)` credits hook (Rule C4) |
| **`subject_groups`** / **`subject_group_items`** | `subject_groups`: `id`, `academic_unit_id` FK, `name`, `stream_code` nullable · `subject_group_items`: `id`, `subject_group_id` FK, `subject_id` FK, `is_mandatory` BOOLEAN | `UNIQUE(subject_group_id, subject_id)` | Reusable core/stream bundles |
| **`subject_enrollments`** | `id` BIGINT PK, `student_enrollment_id` BIGINT FK -> `student_enrollments.id`, `subject_id` FK -> `subjects.id`, `term_id` BIGINT FK nullable -> `terms.id`, `enrollment_type` ENUM(`core`,`elective`,`additional`), `status` ENUM(`active`,`dropped`,`completed`), timestamps | `UNIQUE(student_enrollment_id, subject_id, term_id)`, `INDEX(subject_id, status)` | Decoupled subject mapping (Rule C1: 11–12 & NEP/CBCS) |
| **`grading_scales`** / **`grading_scale_bands`** | `grading_scales`: `id`, `board_id` FK nullable, `name`, `scale_type` ENUM(`percentage_grade`,`marks_band`,`gpa_10`) · `grading_scale_bands`: `id`, `grading_scale_id` FK, `min_percentage` DECIMAL(5,2), `max_percentage` DECIMAL(5,2), `grade_label` VARCHAR(16), `grade_point` DECIMAL(5,2) nullable, `is_passing` BOOLEAN | `INDEX(grading_scale_id, min_percentage, max_percentage)` | Zero-hardcoded grading rules (`DECIMAL(5,2)`) |
| **`promotion_rules`** | `id` BIGINT PK, `academic_session_id` FK, `from_academic_unit_id` FK, `to_academic_unit_id` FK nullable, `min_attendance_percentage` DECIMAL(5,2), `min_pass_percentage` DECIMAL(5,2), `is_auto_promote` BOOLEAN, timestamps | `UNIQUE(academic_session_id, from_academic_unit_id)` | Configurable promotion thresholds |
| **`academic_calendar_events`** | `id` BIGINT PK, `campus_id` BIGINT FK nullable, `academic_session_id` FK, `title` VARCHAR(160), `event_type` ENUM(`holiday`,`exam_window`,`ptm`,`event`,`vacation`), `starts_on` DATE, `ends_on` DATE, `is_instructional_day` BOOLEAN, timestamps | `INDEX(academic_session_id, starts_on, campus_id)` | Owned by `Academic` (Stage 6); consumed by `Communication` |
| **`academic_period_locks`** | `id` BIGINT PK, `campus_id` BIGINT FK nullable, `academic_session_id` FK, `term_id` BIGINT FK nullable, `lock_scope` ENUM(`attendance`,`marks`,`session_all`), `locked_by_user_id` BIGINT FK, `locked_at` TIMESTAMP, timestamps | `INDEX(academic_session_id, lock_scope)` | Prevents post-lock academic edits without Maker-Checker |

### 3.4 Student, Guardian & Staff Tables (Tenant DB — Stage 7)

| Table Name | Key Columns & MySQL 8.4 Types | Indexes & Constraints | Privacy & Lifecycle Rules |
| :--- | :--- | :--- | :--- |
| **`admission_enquiries`** | `id` BIGINT PK, `campus_id` BIGINT FK, `academic_session_id` FK, `target_academic_unit_id` FK, `student_name` VARCHAR(120), `guardian_name` VARCHAR(120), `guardian_phone` VARCHAR(20), `status` ENUM(`new`,`follow_up`,`converted`,`closed`), `notes` TEXT nullable, timestamps | `INDEX(campus_id, academic_session_id, status)` | Pre-application lead |
| **`admission_applications`** | `id` BIGINT PK, `campus_id` BIGINT FK, `academic_session_id` FK, `academic_unit_id` FK, `admission_enquiry_id` BIGINT FK nullable, `application_number` VARCHAR(40), `status` ENUM(`draft`,`submitted`,`verified`,`approved`,`rejected`), `submitted_at` TIMESTAMP nullable, `verified_by_user_id` BIGINT FK nullable, `verified_at` TIMESTAMP nullable, timestamps | `UNIQUE(application_number)`, `INDEX(campus_id, status)` | Online/walk-in application |
| **`students`** | `id` BIGINT PK, `primary_campus_id` BIGINT FK, `user_id` BIGINT FK nullable, `admission_number` VARCHAR(40), `sr_number` VARCHAR(40), `lifecycle_state` ENUM(`enquiry`,`applied`,`verified`,`admitted`,`active`,`promoted`,`transferred`,`alumni`), `full_name` VARCHAR(160), `date_of_birth` DATE, `gender` ENUM(`male`,`female`,`other`), `apaar_id` TEXT nullable *(encrypted)*, `apaar_id_hash` CHAR(64) nullable, `apaar_verified_at` TIMESTAMP nullable, `udise_pen` VARCHAR(24) nullable, `udise_pen_verified_at` TIMESTAMP nullable, `social_category` ENUM(`general`,`sc`,`st`,`obc`,`ews`) nullable, `bpl_status` BOOLEAN nullable, `blood_group` VARCHAR(5) nullable, `effective_join_on` DATE, `effective_leaving_on` DATE nullable, timestamps, softDeletes | `UNIQUE(admission_number)`, `UNIQUE(sr_number)`, `UNIQUE(apaar_id_hash)`, `UNIQUE(udise_pen)`, `INDEX(primary_campus_id, lifecycle_state)` | **ZERO raw Aadhaar.** `social_category`, `bpl_status`, `blood_group` optional, purpose-based & access-restricted |
| **`student_enrollments`** | `id` BIGINT PK, `student_id` BIGINT FK, `campus_id` BIGINT FK, `academic_session_id` FK, `academic_unit_id` FK, `section_id` BIGINT FK, `roll_number` VARCHAR(20) nullable, `enrollment_status` ENUM(`active`,`promoted`,`detained`,`transferred`,`graduated`), `enrolled_on` DATE, `closed_on` DATE nullable, timestamps | `UNIQUE(student_id, academic_session_id)`, `INDEX(campus_id, academic_session_id, section_id)` | **Refinement #1:** Preserves per-session class/section/roll history |
| **`guardians`** | `id` BIGINT PK, `user_id` BIGINT FK nullable, `full_name` VARCHAR(160), `primary_phone` VARCHAR(20), `alternate_phone` VARCHAR(20) nullable, `email` VARCHAR(160) nullable, `address_line` VARCHAR(255) nullable, `occupation` VARCHAR(100) nullable, timestamps, softDeletes | `INDEX(primary_phone)`, `INDEX(user_id)` | Multi-child family anchor (`guardians`, never `parents`) |
| **`guardian_student`** | `id` BIGINT PK, `guardian_id` BIGINT FK, `student_id` BIGINT FK, `relationship` ENUM(`father`,`mother`,`legal_guardian`,`other`), `is_primary_payer` BOOLEAN, `is_emergency_contact` BOOLEAN, timestamps | `UNIQUE(guardian_id, student_id)` | Alphabetical pivot enabling sibling checkout |
| **`staff_departments`** | `id` BIGINT PK, `campus_id` BIGINT FK nullable, `code` VARCHAR(32), `name` VARCHAR(100), timestamps | `UNIQUE(code)` | Department directory |
| **`staff_members`** | `id` BIGINT PK, `primary_campus_id` BIGINT FK, `user_id` BIGINT FK nullable, `staff_department_id` BIGINT FK nullable, `staff_code` VARCHAR(40), `full_name` VARCHAR(160), `designation` VARCHAR(100), `staff_category` ENUM(`teaching`,`non_teaching`), `joining_on` DATE, `status` ENUM(`active`,`on_leave`,`resigned`,`terminated`), `pan_number` TEXT nullable *(encrypted)*, `pan_number_hash` CHAR(64) nullable, `bank_account_number` TEXT nullable *(encrypted)*, `ifsc_code` TEXT nullable *(encrypted)*, `encrypted_base_salary_paisa` TEXT nullable, `encrypted_allowances_paisa` TEXT nullable, `encrypted_gross_salary_paisa` TEXT nullable, timestamps, softDeletes | `UNIQUE(staff_code)`, `UNIQUE(pan_number_hash)`, `INDEX(primary_campus_id, status)` | **Refinement #2:** Encrypted salary uses **`TEXT`** (`EncryptedPaisaCast`), never `BIGINT` |
| **`staff_qualifications`** / **`staff_subject_allocations`** | `staff_qualifications`: `id`, `staff_member_id` FK, `degree`, `institution_name`, `year` · `staff_subject_allocations`: `id`, `campus_id` FK, `academic_session_id` FK, `staff_member_id` FK, `section_id` FK, `subject_id` FK, `is_class_teacher` BOOLEAN | `UNIQUE(academic_session_id, staff_member_id, section_id, subject_id)` | Teacher workload & eligibility |
| **`student_documents`** | `id` BIGINT PK, `student_id` BIGINT FK, `document_type` VARCHAR(60), `s3_path` VARCHAR(255), `mime_type` VARCHAR(100), `file_size_bytes` BIGINT UNSIGNED, `verified_by_user_id` BIGINT FK nullable, `verified_at` TIMESTAMP nullable, timestamps | `INDEX(student_id, document_type)` | Stored strictly under `tenants/{tenant_id}/documents/...` |
| **`certificate_templates`** / **`certificate_issues`** | `certificate_templates`: `id`, `code`, `certificate_type` ENUM(`tc`,`bonafide`,`character`), `html_template` LONGTEXT, `locale` VARCHAR(10) · `certificate_issues`: `id`, `campus_id` FK, `student_id` FK, `student_enrollment_id` FK, `certificate_template_id` FK, `serial_number` VARCHAR(64), `verification_token` CHAR(64), `status` ENUM(`issued`,`cancelled`,`reissued`), `s3_path` VARCHAR(255), `issued_by_user_id` BIGINT FK, `issued_at` TIMESTAMP, timestamps | `UNIQUE(serial_number)`, `UNIQUE(verification_token)`, `INDEX(student_id, status)` | Dynamic TC / Bonafide / Character Certificates |
| **`session_rollover_batches`** | `id` BIGINT PK, `source_session_id` BIGINT FK, `target_session_id` BIGINT FK, `bus_batch_id` VARCHAR(64) nullable, `promoted_count` INT UNSIGNED, `detained_count` INT UNSIGNED, `alumni_count` INT UNSIGNED, `arrears_carried_paisa` BIGINT, `status` ENUM(`dry_run`,`executing`,`completed`,`failed`), `executed_by_user_id` BIGINT FK, timestamps | `INDEX(source_session_id, target_session_id)` | Auditable rollover execution log |

### 3.5 Timetable & Attendance Tables (Tenant DB — Stage 8)

| Table Name | Key Columns & MySQL 8.4 Types | Indexes & Constraints | Purpose |
| :--- | :--- | :--- | :--- |
| **`timetable_slots`** | `id` BIGINT PK, `campus_id` BIGINT FK, `academic_session_id` FK, `section_id` FK, `subject_id` FK, `staff_member_id` FK, `day_of_week` TINYINT UNSIGNED (1–7), `period_number` TINYINT UNSIGNED, `starts_at` TIME, `ends_at` TIME, `room_code` VARCHAR(32) nullable, timestamps | `UNIQUE(campus_id, academic_session_id, section_id, day_of_week, period_number)`, `INDEX(staff_member_id, day_of_week, starts_at)` | Clash-checked weekly timetable |
| **`substitution_assignments`** | `id` BIGINT PK, `campus_id` BIGINT FK, `timetable_slot_id` FK, `substitution_date` DATE, `original_staff_id` BIGINT FK, `substitute_staff_id` BIGINT FK, `assigned_by_user_id` BIGINT FK, `status` ENUM(`assigned`,`completed`,`cancelled`), timestamps | `UNIQUE(timetable_slot_id, substitution_date)`, `INDEX(substitute_staff_id, substitution_date)` | Configurable Substitute Allocator |
| **`attendance_sessions`** | `id` BIGINT PK, `campus_id` BIGINT FK, `academic_session_id` FK, `section_id` FK, `timetable_slot_id` BIGINT FK nullable, `attendance_mode` ENUM(`daily`,`period`), `attendance_date` DATE, `taken_by_user_id` BIGINT FK, `is_finalized` BOOLEAN DEFAULT FALSE, `finalized_at` TIMESTAMP nullable, `is_locked` BOOLEAN DEFAULT FALSE, timestamps | `UNIQUE(section_id, attendance_date, attendance_mode, timetable_slot_id)`, `INDEX(campus_id, attendance_date)` | Header tracking Server-Wins lock state |
| **`attendance_records`** | `id` BIGINT PK, `attendance_session_id` BIGINT FK, `student_enrollment_id` BIGINT FK, `status` ENUM(`present`,`absent`,`late`,`half_day`,`excused`), `remarks` VARCHAR(255) nullable, timestamps | `UNIQUE(attendance_session_id, student_enrollment_id)`, `INDEX(student_enrollment_id, status)` | Individual student attendance row |
| **`offline_sync_batches`** | `id` BIGINT PK, `client_sync_id` CHAR(36), `user_id` BIGINT FK, `campus_id` BIGINT FK, `payload_hash` CHAR(64), `accepted_count` SMALLINT UNSIGNED, `rejected_count` SMALLINT UNSIGNED, `conflict_details_json` JSON nullable, `synced_at` TIMESTAMP | `UNIQUE(client_sync_id)`, `INDEX(user_id, synced_at)` | Idempotent PWA offline sync log |
| **`staff_attendance_records`** / **`staff_leave_requests`** | `staff_attendance_records`: `id`, `campus_id` FK, `staff_member_id` FK, `attendance_date` DATE, `status` ENUM(`present`,`absent`,`half_day`,`on_leave`) · `staff_leave_requests`: `id`, `campus_id` FK, `staff_member_id` FK, `leave_type`, `starts_on` DATE, `ends_on` DATE, `status` ENUM(`pending`,`approved`,`rejected`), `approved_by_user_id` BIGINT FK nullable | `UNIQUE(staff_member_id, attendance_date)` | Staff attendance & substitution trigger |

### 3.6 Fees, Double-Entry Ledger & Reconciliation (Tenant DB — Stage 9)

#### Finance & Ledger ERD

```mermaid
erDiagram
    fee_heads ||--o{ fee_structures : classifies
    fee_structures ||--o{ fee_installments : schedules
    student_enrollments ||--o{ fee_invoices : billed
    fee_invoices ||--o{ fee_invoice_items : contains
    guardians ||--o{ payment_transactions : initiates
    payment_transactions ||--o{ payment_transaction_allocations : splits
    fee_invoices ||--o{ payment_transaction_allocations : settles
    payment_transactions ||--o{ fee_receipts : issues
    fee_receipts ||--o{ fee_receipt_allocations : covers
    fee_invoices ||--o{ fee_receipt_allocations : credited
    ledger_transactions ||--o{ ledger_entries : groups
    ledger_accounts ||--o{ ledger_entries : posts
    fee_receipts ||--o| reversal_entries : reversed_by
    fee_invoices ||--o{ credit_notes : adjusted_by
    payment_transactions ||--o{ reconciliation_exceptions : flags
```

#### Finance Tables (`BIGINT` `*_paisa` Strictly Enforced)

| Table Name | Key Columns & MySQL 8.4 Types | Indexes & Constraints | Financial & Audit Rules |
| :--- | :--- | :--- | :--- |
| **`fee_heads`** | `id` BIGINT PK, `code` VARCHAR(32), `name` VARCHAR(100), `head_type` ENUM(`tuition`,`admission`,`exam`,`transport`,`hostel`,`security_deposit`,`late_fee`,`cheque_bounce_penalty`,`other`), `is_refundable` BOOLEAN, `is_proratable_mid_session` BOOLEAN, `default_ledger_account_id` BIGINT FK, timestamps | `UNIQUE(code)` | Maps directly to `LedgerAccount` |
| **`fee_structures`** / **`fee_installments`** | `fee_structures`: `id`, `campus_id` FK, `academic_session_id` FK, `academic_unit_id` FK, `fee_head_id` FK, `frequency` ENUM(`monthly`,`quarterly`,`term`,`semester`,`annual`,`one_time`), `amount_paisa` BIGINT · `fee_installments`: `id`, `fee_structure_id` FK, `term_id` FK nullable, `label` VARCHAR(80), `due_on` DATE, `amount_paisa` BIGINT | `UNIQUE(campus_id, academic_session_id, academic_unit_id, fee_head_id)` | All amounts signed `BIGINT` `*_paisa` |
| **`fee_invoices`** | `id` BIGINT PK, `campus_id` BIGINT FK, `academic_session_id` FK, `student_id` BIGINT FK, `student_enrollment_id` BIGINT FK, `invoice_number` VARCHAR(48), `billing_type` ENUM(`regular`,`mid_session_prorata`,`arrear_carry_forward`,`cheque_bounce_penalty`), `total_amount_paisa` BIGINT, `concession_amount_paisa` BIGINT DEFAULT 0, `paid_amount_paisa` BIGINT DEFAULT 0, `balance_paisa` BIGINT, `due_on` DATE, `status` ENUM(`unpaid`,`partial`,`paid`,`cancelled`), timestamps | `UNIQUE(invoice_number)`, `INDEX(student_id, status)`, `INDEX(campus_id, academic_session_id, due_on)` | Balances updated atomically within `DB::transaction()` |
| **`fee_invoice_items`** | `id` BIGINT PK, `fee_invoice_id` BIGINT FK, `fee_head_id` BIGINT FK, `fee_installment_id` BIGINT FK nullable, `description` VARCHAR(160), `amount_paisa` BIGINT, `concession_paisa` BIGINT DEFAULT 0, `net_amount_paisa` BIGINT, timestamps | `INDEX(fee_invoice_id)` | Line-level breakdown per `FeeHead` |
| **`ledger_accounts`** | `id` BIGINT PK, `campus_id` BIGINT FK nullable, `code` VARCHAR(32), `name` VARCHAR(120), `account_type` ENUM(`asset`,`liability`,`income`,`expense`,`student_receivable`), `tally_ledger_name` VARCHAR(120) nullable, `is_system` BOOLEAN, timestamps | `UNIQUE(code)` | Chart of accounts + Tally mapping |
| **`ledger_transactions`** | `id` BIGINT PK, `campus_id` BIGINT FK, `academic_session_id` FK, `transaction_number` VARCHAR(48), `reference_type` VARCHAR(60), `reference_id` BIGINT, `description` VARCHAR(255), `posted_at` TIMESTAMP, `created_by` BIGINT FK nullable -> `users.id`, `created_at` TIMESTAMP | `UNIQUE(transaction_number)`, `INDEX(reference_type, reference_id)`, `INDEX(campus_id, posted_at)` | **Refinement #3:** Parent journal header; append-only (NO `updated_at`/`deleted_at`) |
| **`ledger_entries`** | `id` BIGINT PK, `ledger_transaction_id` BIGINT FK, `campus_id` BIGINT FK, `ledger_account_id` BIGINT FK, `student_id` BIGINT FK nullable, `debit_paisa` BIGINT NOT NULL DEFAULT 0, `credit_paisa` BIGINT NOT NULL DEFAULT 0, `narration` VARCHAR(255) nullable, `created_at` TIMESTAMP | `INDEX(ledger_transaction_id)`, `INDEX(ledger_account_id, created_at)`, `INDEX(student_id, created_at)`, `CHECK ((debit_paisa > 0 AND credit_paisa = 0) OR (credit_paisa > 0 AND debit_paisa = 0))` | **Refinement #3:** Single-sided non-negative legs; `SUM(debit_paisa) === SUM(credit_paisa)` per `ledger_transaction_id`; append-only |
| **`payment_transactions`** | `id` BIGINT PK, `campus_id` BIGINT FK, `guardian_id` BIGINT FK nullable, `primary_student_id` BIGINT FK nullable, `idempotency_key` VARCHAR(128), `provider` VARCHAR(40), `gateway_order_id` VARCHAR(120) nullable, `gateway_payment_id` VARCHAR(120) nullable, `payment_mode` ENUM(`upi`,`qr`,`virtual_account`,`card`,`netbanking`,`cash`,`cheque`,`neft`), `amount_paisa` BIGINT, `status` ENUM(`initiated`,`pending`,`captured`,`failed`,`abandoned`,`refunded`,`disputed`), `is_sibling_checkout` BOOLEAN DEFAULT FALSE, `gateway_meta_json` JSON nullable, `captured_at` TIMESTAMP nullable, timestamps | `UNIQUE(idempotency_key)`, `UNIQUE(provider, gateway_payment_id)`, `INDEX(status, created_at)` | Gateway/UPI checkout & webhook idempotency (PII-scrubbed meta) |
| **`payment_transaction_allocations`** | `id` BIGINT PK, `payment_transaction_id` BIGINT FK, `student_id` BIGINT FK, `fee_invoice_id` BIGINT FK, `allocated_amount_paisa` BIGINT, timestamps | `INDEX(payment_transaction_id)`, `INDEX(fee_invoice_id)` | Splits single sibling checkout across 2+ children |
| **`fee_receipts`** | `id` BIGINT PK, `campus_id` BIGINT FK, `academic_session_id` FK, `student_id` BIGINT FK, `payment_transaction_id` BIGINT FK nullable, `receipt_number` VARCHAR(48), `payment_mode` ENUM(`cash`,`upi`,`qr`,`virtual_account`,`gateway`,`cheque`,`neft`), `total_received_paisa` BIGINT, `receipt_date` DATE, `cheque_number` VARCHAR(32) nullable, `cheque_bank` VARCHAR(100) nullable, `collected_by_user_id` BIGINT FK nullable, `ledger_transaction_id` BIGINT FK, `posted_at` TIMESTAMP, `created_at` TIMESTAMP | `UNIQUE(receipt_number)`, `INDEX(student_id, receipt_date)`, `INDEX(campus_id, posted_at)` | **100% Append-Only** (NO `updated_at`/`deleted_at`; reversals live in `reversal_entries`) |
| **`fee_receipt_allocations`** | `id` BIGINT PK, `fee_receipt_id` BIGINT FK, `fee_invoice_id` BIGINT FK, `amount_paisa` BIGINT, `created_at` TIMESTAMP | `INDEX(fee_receipt_id)`, `INDEX(fee_invoice_id)` | Ties receipt strictly to invoices |
| **`concession_requests`** | `id` BIGINT PK, `campus_id` BIGINT FK, `student_id` BIGINT FK, `fee_invoice_id` BIGINT FK, `approval_request_id` BIGINT FK, `concession_type` VARCHAR(60), `amount_paisa` BIGINT, `percentage` DECIMAL(5,2) nullable, `ledger_transaction_id` BIGINT FK nullable, `status` ENUM(`pending`,`approved`,`rejected`), timestamps | `INDEX(student_id, status)` | Maker-Checker concession tracking |
| **`credit_notes`** | `id` BIGINT PK, `campus_id` BIGINT FK, `student_id` BIGINT FK, `fee_invoice_id` BIGINT FK, `approval_request_id` BIGINT FK, `credit_note_number` VARCHAR(48), `amount_paisa` BIGINT, `reason` TEXT, `ledger_transaction_id` BIGINT FK, `issued_at` TIMESTAMP, `created_at` TIMESTAMP | `UNIQUE(credit_note_number)` | Append-only invoice adjustments & TC cancellations |
| **`reversal_entries`** | `id` BIGINT PK, `campus_id` BIGINT FK, `original_fee_receipt_id` BIGINT FK, `approval_request_id` BIGINT FK nullable, `reversal_number` VARCHAR(48), `reversal_reason` ENUM(`cashier_error`,`wrong_head`,`cheque_bounce`,`other`), `bank_reference` VARCHAR(80) nullable, `amount_paisa` BIGINT, `ledger_transaction_id` BIGINT FK, `reversed_at` TIMESTAMP, `created_at` TIMESTAMP | `UNIQUE(original_fee_receipt_id)`, `UNIQUE(reversal_number)` | Immutable receipt reversal / cheque bounce proof |
| **`reconciliation_exceptions`** | `id` BIGINT PK, `campus_id` BIGINT FK, `payment_transaction_id` BIGINT FK nullable, `student_id` BIGINT FK nullable, `exception_type` ENUM(`timeout_mismatch`,`duplicate_payment`,`overpayment`,`unmatched_virtual_credit`,`webhook_orphan`), `amount_paisa` BIGINT, `status` ENUM(`open`,`allocated_to_advance`,`refund_pending`,`resolved`), `resolution_notes` TEXT nullable, `resolved_by_user_id` BIGINT FK nullable, `resolved_at` TIMESTAMP nullable, timestamps | `INDEX(campus_id, status, exception_type)` | Surfaces anomalies & overpayments |
| **`counter_closing_reports`** | `id` BIGINT PK, `campus_id` BIGINT FK, `cashier_user_id` BIGINT FK, `closing_date` DATE, `cash_paisa` BIGINT, `upi_paisa` BIGINT, `cheque_paisa` BIGINT, `bank_transfer_paisa` BIGINT, `total_paisa` BIGINT, `status` ENUM(`open`,`closed`,`verified`), `closed_at` TIMESTAMP nullable, timestamps | `UNIQUE(campus_id, cashier_user_id, closing_date)` | Daily cashier closing & Tally tie-out |
| **`financial_period_locks`** | `id` BIGINT PK, `campus_id` BIGINT FK nullable, `academic_session_id` FK, `locked_until_on` DATE, `is_session_closed` BOOLEAN DEFAULT FALSE, `locked_by_user_id` BIGINT FK, `locked_at` TIMESTAMP, timestamps | `INDEX(academic_session_id, campus_id)` | Blocks backdated financial writes |

### 3.7 LMS, Examinations & Communication Tables (Tenant DB — Stages 10–12)

| Table Name | Key Columns & MySQL 8.4 Types | Indexes & Constraints | Purpose |
| :--- | :--- | :--- | :--- |
| **`homework_assignments`** | `id` BIGINT PK, `campus_id` BIGINT FK, `academic_session_id` FK, `section_id` FK, `subject_id` FK, `assigned_by_staff_id` BIGINT FK, `title` VARCHAR(160), `description` TEXT, `due_at` TIMESTAMP, `attachment_s3_path` VARCHAR(255) nullable, `max_marks` DECIMAL(5,2) nullable, timestamps | `INDEX(section_id, due_at)` | Signed S3 URLs under `tenants/{tenant_id}/lms/...` |
| **`homework_submissions`** | `id` BIGINT PK, `homework_assignment_id` BIGINT FK, `student_enrollment_id` BIGINT FK, `submission_text` TEXT nullable, `attachment_s3_path` VARCHAR(255) nullable, `submitted_at` TIMESTAMP, `marks_awarded` DECIMAL(5,2) nullable, `teacher_feedback` TEXT nullable, `reviewed_by_user_id` BIGINT FK nullable, `reviewed_at` TIMESTAMP nullable, timestamps | `UNIQUE(homework_assignment_id, student_enrollment_id)` | Student coursework & teacher grading |
| **`study_materials`** | `id` BIGINT PK, `campus_id` BIGINT FK, `academic_unit_id` FK, `subject_id` FK, `uploaded_by_staff_id` BIGINT FK, `title` VARCHAR(160), `s3_path` VARCHAR(255), `mime_type` VARCHAR(100), timestamps | `INDEX(academic_unit_id, subject_id)` | Secure downloadable resources |
| **`exams`** | `id` BIGINT PK, `campus_id` BIGINT FK, `academic_session_id` FK, `term_id` FK, `grading_scale_id` BIGINT FK, `name` VARCHAR(120), `exam_type` ENUM(`periodic`,`half_yearly`,`annual`,`unit_test`,`internal`,`semester`), `is_published` BOOLEAN DEFAULT FALSE, `published_at` TIMESTAMP nullable, timestamps | `INDEX(academic_session_id, term_id, campus_id)` | Term-scoped exam header |
| **`exam_schedules`** | `id` BIGINT PK, `exam_id` BIGINT FK, `academic_unit_id` FK, `subject_id` FK, `component_type` ENUM(`theory`,`practical`,`internal`,`external`,`project`), `exam_date` DATE, `max_marks` DECIMAL(5,2), `pass_marks` DECIMAL(5,2), `weightage_percentage` DECIMAL(5,2) DEFAULT 100.00, timestamps | `UNIQUE(exam_id, academic_unit_id, subject_id, component_type)` | Supports theory/practical & Stage 14 components (Rule C4) |
| **`marks_entries`** | `id` BIGINT PK, `exam_schedule_id` BIGINT FK, `student_enrollment_id` BIGINT FK, `marks_obtained` DECIMAL(5,2) nullable, `is_absent` BOOLEAN DEFAULT FALSE, `is_exempt_mid_session` BOOLEAN DEFAULT FALSE, `attempt_number` TINYINT UNSIGNED DEFAULT 1, `is_backlog` BOOLEAN DEFAULT FALSE, `is_locked` BOOLEAN DEFAULT FALSE, `entered_by_user_id` BIGINT FK, `locked_at` TIMESTAMP nullable, timestamps | `UNIQUE(exam_schedule_id, student_enrollment_id, attempt_number)`, `INDEX(student_enrollment_id)` | `DECIMAL(5,2)` scores + Stage 14 backlog hooks |
| **`marks_modification_requests`** | `id` BIGINT PK, `marks_entry_id` BIGINT FK, `approval_request_id` BIGINT FK, `modification_type` ENUM(`re_evaluation`,`grace_marks`,`clerical_error`), `old_marks` DECIMAL(5,2) nullable, `proposed_marks` DECIMAL(5,2), `status` ENUM(`pending`,`approved`,`rejected`), timestamps | `INDEX(marks_entry_id, status)` | Post-lock Maker-Checker marks history |
| **`report_card_batches`** / **`student_report_cards`** | `report_card_batches`: `id`, `campus_id` FK, `exam_id` FK, `academic_unit_id` FK, `bus_batch_id` VARCHAR(64), `total_students` INT UNSIGNED, `processed_students` INT UNSIGNED, `failed_students` INT UNSIGNED, `status` ENUM(`queued`,`processing`,`completed`,`partial_failed`,`failed`), timestamps · `student_report_cards`: `id`, `report_card_batch_id` FK, `exam_id` FK, `student_enrollment_id` FK, `s3_path` VARCHAR(255), `version_number` SMALLINT UNSIGNED, `stale_regeneration_required` BOOLEAN DEFAULT FALSE, `generated_at` TIMESTAMP | `UNIQUE(exam_id, student_enrollment_id, version_number)` | 2,000-PDF batch tracking & pre-generated signed URLs |
| **`circulars`** / **`ptm_schedules`** | `circulars`: `id`, `campus_id` FK nullable, `academic_session_id` FK, `title` VARCHAR(180), `body_en` TEXT, `body_hi` TEXT nullable, `audience_scope` JSON, `published_by_user_id` BIGINT FK, `published_at` TIMESTAMP nullable, timestamps · `ptm_schedules`: `id`, `campus_id` FK, `academic_session_id` FK, `section_id` FK nullable, `ptm_date` DATE, `starts_at` TIME, `ends_at` TIME | `INDEX(academic_session_id, published_at)` | Bilingual English/Hindi notices & PTM slots |
| **`message_dispatches`** | `id` BIGINT PK, `campus_id` BIGINT FK nullable, `circular_id` BIGINT FK nullable, `recipient_guardian_id` BIGINT FK nullable, `recipient_user_id` BIGINT FK nullable, `category` VARCHAR(50), `channel` ENUM(`push`,`whatsapp`,`dlt_sms`), `template_code` VARCHAR(64) nullable, `provider_message_id` VARCHAR(128) nullable, `status` ENUM(`queued`,`sent`,`delivered`,`failed`,`skipped_no_consent`,`halted_zero_credit`), `fallback_parent_dispatch_id` BIGINT FK nullable, `credits_debited` INT UNSIGNED DEFAULT 0, `dispatched_at` TIMESTAMP nullable, `delivered_at` TIMESTAMP nullable, timestamps | `INDEX(provider_message_id)`, `INDEX(status, channel, created_at)` | Consent-aware fallback & delivery ledger |
| **`message_credit_ledgers`** | `id` BIGINT PK, `entry_type` ENUM(`allocation`,`debit`,`refund_adjustment`), `credits_delta` BIGINT, `balance_after` BIGINT, `reference_type` VARCHAR(60) nullable, `reference_id` BIGINT nullable, `created_at` TIMESTAMP | `INDEX(created_at)` | Stage 12 hard sending cap; Stage 16 wallet basis |

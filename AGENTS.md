# AGENTS.md — Indian Education ERP Governance & Engineering Rules

**Authority:** This file governs all AI-assisted planning, documentation, code generation, testing, and refactoring inside Google Antigravity. Read this file and the relevant `docs/adr/` records before proposing any plan or modifying any file.

**Active Roadmap Baseline:** `docs/14-development-roadmap-v1.2.md` (never overwrite `docs/14-development-roadmap-v1.1.md`).

---

## 1. Current Phase Lock

* **Active Stage:** Stage 7 Complete ✅ (`8 / 19`) — Awaiting Explicit Stage 8 Approval
* **Allowed Actions Now:** Maintenance fixes strictly within completed Stages 4–7 (`Platform`, `IAM`, `Academic`, `Staff`, `Student`), or Stage 8 architecture/planning once requested.
* **Strictly Forbidden Until Explicit Stage 8+ Approval:** Building Stage 8+ modules (`timetable_slots`, `substitution_assignments`, `attendance_*`, `fee_*`, `ledger_*`, LMS `homework_*`, `exams`, `marks_*`, `report_cards`, `circulars`, Transport/Hostel/Library) or installing `barryvdh/laravel-dompdf`, `nwidart/laravel-modules`, or Flux Pro.

---

## 2. Locked Technology Stack

* **Backend:** Laravel 13 · PHP 8.3+ · MySQL 8.4 LTS · Redis
* **Back-Office UI:** FilamentPHP v5 · Livewire v4 · Tailwind CSS v4.1+
* **Parent/Student/Mobile UI:** Custom Livewire v4 · Tailwind CSS v4.1+ · Alpine.js (PWA)
* **Multi-Tenancy:** `stancl/tenancy` v3.x stable + `TENANCY_MODE=saas|standalone`
* **Queues:** Redis + `Bus::batch` (`php artisan queue:work` on Windows local dev; Laravel Horizon on Linux VPS production)
* **Quality Gates:** PestPHP · Larastan (Level 6+) · Laravel Pint

Never introduce unapproved frameworks, paid UI libraries (e.g., Flux Pro), or conflicting modular packages (e.g., `nwidart/laravel-modules`) without a human-approved ADR.

---

## 3. Non-Negotiable Architectural Guardrails

### Rule 1 — Strict Tenancy & Connection Separation
* This platform uses **Database-per-Institution** via `stancl/tenancy` v3.x (`Central Control DB` + per-institution `Tenant DB`), with multi-campus scoping via `campus_id` inside the Tenant DB.
* Central models **MUST** explicitly use `CentralConnection`.
* Tenant models **MUST** explicitly use `TenantConnection`.
* **NEVER** apply single-database `BelongsToTenant` traits or redundant `tenant_id` columns inside tenant-database tables.
* Standalone installations (`TENANCY_MODE=standalone`) must execute through the same tenant-aware application architecture pointing to a dedicated institutional DB — never fork codebases.
* All cache keys, queue payloads, and S3 storage paths (`tenants/{tenant_id}/...`) must remain strictly tenant-isolated.

### Rule 2 — Modular Monolith Boundaries (Pure PSR-4 `app/Modules/`)
* Organize business domains cleanly under `app/Modules/{ModuleName}/` with a dedicated `ModuleServiceProvider`.
* Keep Controllers and Filament Resources thin — delegate all business logic to modular `Action` or `Service` classes.
* **Cross-Module Transactional Operations:** Use explicit Service/Action interfaces wrapped in `DB::transaction()`.
* **Decoupled Side Effects & Notifications:** Use Laravel Events & Listeners.
* **NEVER** directly query, update, or delete another module's database tables from outside that module.

### Rule 3 — Financial Integrity & Double-Entry Ledger
* **NEVER** use `FLOAT`, `DOUBLE`, or `DECIMAL` for monetary values. All unencrypted monetary columns (fees, invoices, payments, receipts, credit notes, ledger rows, counter closings, refunds) **MUST** use signed **`BIGINT` stored in paisa (`*_paisa`)**. Reserve `DECIMAL(5,2)` strictly for non-monetary decimals (marks, percentages, attendance rates, and future academic credits). Encrypted monetary PII (such as staff salary fields) **MUST** use `TEXT` columns backed by a custom integer-paisa encrypted cast (never `BIGINT`).
* All fee obligations, payments, discounts, refunds, late fees, and cheque bounces **MUST** be written to an append-only double-entry ledger (`ledger_transactions` + balanced `ledger_entries`) inside `DB::transaction()`.
* **NEVER** `UPDATE` or `DELETE` posted fee receipts or ledger rows. Corrections must be posted as Maker-Checker approved Reversal / Credit-Note entries.
* Enforce payment webhook idempotency, duplicate-payment prevention, reconciliation exception logging, and Financial Period Locking on closed academic sessions.

### Rule 4 — Privacy, Zero Raw Aadhaar & PII Protection
* **NEVER** create database columns, forms, or APIs that store raw 12-digit Aadhaar numbers. Use APAAR ID / UDISE PEN and verification flags instead.
* Mark `social_category`, `bpl_status`, and `blood_group` as **optional, purpose-based, and access-restricted** fields.
* Encrypt sensitive PII (`apaar_id`, `pan_number`, bank accounts, salary fields) using Laravel `encrypted` casts. Where searching or uniqueness checks are required on encrypted columns, maintain a deterministic **HMAC-SHA256 blind index** column (e.g., `apaar_id_hash`).
* **NEVER** log sensitive student, guardian, or financial PII (phone numbers, addresses, emails, tokens, APAAR, bank details) in application logs, exception traces, or queue failure payloads.
* Mask sensitive fields in UI by default; every "View Full" reveal must be role-authorized and recorded in the tamper-evident audit log.

### Rule 5 — Tamper-Evident Audit Logging
* Sensitive actions (approvals, fee reversals, marks edits, role changes, sensitive PII reveals) must write to an append-only audit log implementing SHA-256 hash-chaining (`previous_hash` + `row_hash`) with external append-only backup export support.

### Rule 6 — MySQL 8.4 DDL & Tenant Migrations
* MySQL DDL statements (`CREATE TABLE`, `ALTER TABLE`) perform implicit commits and cannot be rolled back inside SQL transactions.
* **NEVER** wrap schema migrations inside `DB::transaction()` assuming automatic rollback.
* Every tenant migration must include an explicit, tested `down()` method and execute through the **Resumable Tenant-wise Migration Runner** with per-tenant failure isolation and logging.

### Rule 7 — Resilient Offline Attendance PWA Rules
* Offline IndexedDB storage must hold only minimal data (`student_id`, `roll_no`, `name`) — never cache guardian phone numbers or addresses offline.
* Every offline attendance batch must carry a client-generated UUID `client_sync_id` to prevent duplicate syncs.
* Enforce **Server-Wins conflict resolution**, surface rejected items in a Failed Sync Drawer, and guard against `401/419` session expiry without wiping unsynced local records.

### Rule 8 — Consent-Aware Communication & Cost Guard
* Notification fallback order: `Web/App Push → WhatsApp Business API → TRAI DLT SMS`.
* Fallback logic must verify recipient consent, real delivery status, approved template status, and provider availability before escalating channels — never broadcast blindly across all channels.
* Respect institution message credit caps before dispatching billable WhatsApp/SMS messages.

---

## 4. Mandatory 7-Step Antigravity Execution Protocol

1. **Context Inspection:** Read `AGENTS.md`, `docs/00-glossary-and-conventions.md`, relevant PRDs, and `docs/adr/` before planning.
2. **Implementation Plan First:** Present a concise plan listing exact files to create/modify, DB impact, security impact, and tests. **Wait for human approval** before writing code or modifying schemas.
3. **Strict Scope Discipline:** Modify only approved files for the single active module/task. Do not perform unrequested refactors.
4. **No Destructive Operations:** Never run `migrate:fresh`, drop tables, delete migrations, or alter production configs without explicit human approval.
5. **Mandatory Verification Gate (Stages 4+):** Before marking any implementation task complete, run and report results for:
   * `php artisan test` (PestPHP unit, feature, API, and **mandatory cross-tenant isolation test**)
   * `./vendor/bin/phpstan analyse` (Larastan Level 6+)
   * `./vendor/bin/pint --test` (Laravel Pint formatting)
6. **Realistic Indian Demo Seeder:** Every feature module (Stages 6+) must update `TenantDemoSeeder` with realistic Indian institutional seed data so end-to-end flows can be tested immediately.
7. **Documentation & ADR Sync:** Never override a locked decision in `docs/adr/`. Update relevant docs and progress trackers after every approved milestone.

---

## 5. Naming & Glossary Discipline

Strictly follow `docs/00-glossary-and-conventions.md` for all database tables, Eloquent models, API payloads, Filament labels, and UI copy once locked in Stage 0. Never invent synonyms for canonical domain terms.
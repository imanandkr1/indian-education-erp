# Indian Education ERP — Master Product Requirements Document (Platform PRD)

**Document Stage:** Stage 1 (Platform-Wide Requirements)  
**Canonical Terminology:** [`docs/00-glossary-and-conventions.md`](00-glossary-and-conventions.md)  
**Capacity Baseline:** [`docs/00-product-vision.md`](00-product-vision.md) (2,000-student pilot on 2 vCPU / 8 GB RAM VPS)

---

## 1. Platform Scope & Architectural Mandates

This Master PRD defines all platform-wide functional and non-functional requirements shared across **Release 1 (School ERP MVP)**, **Release 2 (Advanced School ERP)**, **Release 3 (College & University ERP)**, and **Release 4 (Commercial & India Compliance Scale)**.

### 1.1 SaaS + Standalone Parity (`TENANCY_MODE=saas|standalone`)
- **Single Unified Codebase:** Both multi-tenant SaaS (`TENANCY_MODE=saas`) and single-institution standalone (`TENANCY_MODE=standalone`) deployments run from identical Laravel 13 modular code (`app/Modules/`). Per-client code forks are strictly forbidden.
- **Database-per-Institution (`stancl/tenancy` v3.x):**
  - **Central Control DB (`CentralConnection`):** Holds `tenants`, `domains`, `organisations`, subscription plans, module feature flags, platform-level `MessageCreditLedger` allocations, and central operator audit records.
  - **Tenant DB (`TenantConnection`):** Dedicated MySQL 8.4 LTS database per `Institution`. Operational tables never include a `tenant_id` column and never mix `BelongsToTenant` single-DB patterns.
  - **Standalone Execution:** `TENANCY_MODE=standalone` initializes the exact same tenant context pointing to the dedicated institutional Tenant DB so every Policy, AuditLog, Maker-Checker rule, and migration path behaves identically.
- **Strict Resource Isolation:**
  - Redis cache keys and `Bus::batch` queue job payloads are tenant-prefixed and context-restored per job.
  - S3-compatible object storage enforces tenant-isolated prefixes (`tenants/{tenant_id}/...`) via `FilesystemTenancyBootstrapper`; all sensitive downloads (documents, homework files, report cards) use short-lived signed URLs.

### 1.2 Multi-Campus Scoping Rules (`campus_id`)
- An `Institution` with multiple physical sites (`Campus`es) operates inside **one shared Tenant DB** scoped by `campus_id`.
- **Mandatory Scoping:** Every campus-bound operational record (`enrollments`, `timetable_slots`, `attendance_sessions`, `fee_structures`, `fee_invoices`, `fee_receipts`, `counter_closing_reports`, `exams`, `staff_members`) links to `campus_id`.
- **Role-Based Visibility:**
  - Campus-level staff (`School Admin` assigned to Campus A, `Accountant` at Campus A, `Class Teacher`) see and mutate only records matching their authorized `campus_id`(s).
  - Institutional leaders (`Principal`, institution-wide `School Admin`) and `Organisation Admin`s can inspect individual campuses or view consolidated multi-campus dashboards and Tally/financial summaries.
  - Cross-campus student transfers within the same `Institution` preserve `AdmissionNumber` and `ScholarRegisterNumber` while closing the old `Campus` `Enrollment` and opening a new `Campus` `Enrollment` with full ledger continuity.

---

## 2. Platform-Wide Non-Functional Requirements

| Category | Requirement Specification |
| :--- | :--- |
| **Performance & Concurrency** | Must satisfy all Stage 0 SLAs for a 2,000-student pilot on 2 vCPU / 8 GB RAM VPS: 150 normal concurrent sessions (p95 ≤ 300 ms); **800 concurrent active user sessions** (5-min window, ~50–80 req/sec peak, p95 ≤ 800 ms) on result day via pre-generated signed S3 PDFs; 150 attendance submissions/min; 50 checkouts/min + 100 webhooks/min; ≤ 15 s / ≤ 60 s Excel import; **≤ 15 min** batch 2,000-PDF report cards. |
| **Monetary Precision** | All money values stored strictly as **`BIGINT` in paisa (`*_paisa`)**. `DECIMAL(5,2)` reserved strictly for marks, percentages, attendance rates, and future academic credits. Zero `FLOAT`/`DOUBLE` anywhere. |
| **Database & Migrations** | MySQL 8.4 LTS. Because DDL (`CREATE TABLE`, `ALTER TABLE`) causes implicit commits in MySQL, schema migrations must never rely on `DB::transaction()` rollback. Every tenant migration must include an explicit, tested `down()` method and run via the **Resumable Tenant-wise Migration Runner** with per-tenant checkpointing and failure isolation. |
| **Localization & Time** | Full English (`en`) and Hindi (`hi`) UI and template localization readiness (including UTF-8 Devanagari PDF rendering). Timestamps stored in UTC; displayed in `IST (Asia/Kolkata)` with Indian numbering (`₹1,00,000.00`). |
| **Queue & Worker Parity** | Windows local development (`php artisan queue:work`) and Linux VPS production (`Supervisor + Laravel Horizon`) must process `Bus::batch` chunks identically with zero tenant-context leaks between queued jobs. |
| **Observability & Health** | Dedicated `/health` endpoint verifying DB, Redis, and queue connectivity without exposing tenant PII. Structured logs strip all PII/tokens/secrets. |

---

## 3. Shared Core Governance & Technical Engines

### 3.1 Reusable Maker-Checker Approval Engine (`ApprovalRequest`)
High-risk institutional actions require dual control enforced at the Action/Service layer (`IAM` module):
- **Workflow Lifecycle:** `Pending → Approved | Rejected | Cancelled | Expired`.
- **Segregation of Duties (Non-Negotiable):** The `maker_user_id` **MUST NEVER** equal `checker_user_id`, even if the same user holds multiple elevated roles (`School Admin` + `Principal`).
- **Atomic Execution:** Approving an `ApprovalRequest` executes the underlying domain action (e.g., posting a `ReversalEntry`, applying a `ConcessionRequest`, unlocking marks, unlocking a `FinancialPeriodLock`) inside a single `DB::transaction()` and writes to `audit_logs`.
- **Mandatory Reason Capture:** Both submission (`maker_reason`) and approval/rejection (`checker_reason`) require explicit non-empty justification text.
- **Auditable Scope:** Required for fee concessions/waivers, posted receipt reversals/credit notes, mid-session TC dues waivers, post-lock attendance edits, post-lock exam marks edits/grace/re-evaluation, certificate cancellations/re-issuance, RBAC role escalations, and closed-period unlocks.

### 3.2 Tamper-Evident Audit Logging (`AuditLog`)
- **Append-Only Enforcement:** `audit_logs` rows are strictly insert-only at application and DB-privilege levels (`UPDATE` and `DELETE` forbidden).
- **SHA-256 Hash Chaining:** Each row records `previous_hash` (referencing the immediately preceding row's `row_hash` within the tenant log stream) and `row_hash = SHA256(previous_hash || canonical_payload_json || actor_id || occurred_at)`.
- **Verification & Off-Site Protection:** Includes a periodic integrity verification command checking chain continuity and scheduled export to append-only/object-lock external S3/R2 storage.
- **Mandatory Audited Events:** Authentication anomalies, RBAC role/permission changes, every Maker-Checker submission & decision, all financial ledger postings/reversals/period locks, all post-lock marks/attendance modifications, certificate issuances, and **every sensitive PII "View Full" reveal**.

### 3.3 Consent-Aware Communication & Fallback Engine
- **Channel Fallback Order (Strictly Enforced):**
  1. **Web / App Push Notification** *(Primary — zero variable messaging cost)*
  2. **Official WhatsApp Business Cloud API** *(Escalation Channel 1)*
  3. **TRAI DLT-Compliant SMS** *(Escalation Channel 2 — last-resort billable fallback)*
- **Smart Routing Rules (Zero Blind Broadcast):**
  - Escalation from Push → WhatsApp → DLT SMS **MUST** evaluate all four gates before dispatching on the next channel:
    1. **Recipient Consent:** Explicit opt-in in `parental_consents` for that channel and category (e.g., attendance alert vs. fee reminder vs. general circular; statutory/emergency security OTPs follow permitted regulatory rules).
    2. **Real Delivery Status:** Wait for an asynchronous delivery/read receipt or configurable grace window (e.g., Push unacknowledged/device unregistered) before falling back—never fire all 3 channels simultaneously.
    3. **Approved Template Status:** Meta-approved WhatsApp template ID or registered TRAI DLT PE ID + Template ID verified active.
    4. **Provider & Credit Availability:** Active provider circuit-breaker healthy and institutional credit balance > 0.
- **Stage 12 MVP Cost Guard vs. Stage 16 Commercial Wallet Split:**
  - **Stage 12 (Release 1 MVP):** Per-institution **Message Credit Counter & Hard Sending Cap** (`MessageCreditLedger`). Platform Super Admin allocates trial/manual credits; each billable WhatsApp/DLT SMS deducts credits atomically (`debit` on dispatch reservation with reconciliation on failure), and billable sending halts automatically when balance reaches zero (Push remains unaffected).
  - **Stage 16 (Release 4 Commercialization):** Expands `MessageCreditLedger` into a self-serve **Commercial Messaging Wallet** with payment-gateway top-ups, GST invoicing, per-channel rate cards, and automated low-balance alerts.

### 3.4 Resilient Offline PWA Standards
- **Data Minimization Offline:** Browser IndexedDB may cache **ONLY** `{ student_id, enrollment_id, roll_number, student_name }` for the teacher's active classes/sections. **NEVER** cache guardian phone numbers, emails, addresses, APAAR IDs, or fee balances offline.
- **Idempotent Sync:** Every offline submission carries a client-generated UUID v4 `client_sync_id`. Re-sending the same batch returns an idempotent acknowledgement without creating duplicate `AttendanceRecord` rows.
- **Conflict Resolution (Server-Wins):** If an `AttendanceSession` is already finalized/locked on the server (e.g., modified by Admin/Web), conflicting offline marks are cleanly rejected per-session/per-record and surfaced in the teacher's **Failed Sync Drawer** for manual resolution—never silently overwritten.
- **Session Expiry Guard (`401 / 419`):** Expired auth/CSRF tokens during background sync pause the sync loop, display a non-destructive re-authentication prompt, and **never wipe pending IndexedDB records**.

---

## 4. Privacy, Security & DPDP Act 2023 / Rules 2025 Governance

### 4.1 Zero Raw Aadhaar & PII Minimization
- **Zero Raw Aadhaar:** Storing, collecting, validating, or transmitting raw 12-digit Aadhaar numbers is **strictly prohibited** across all DB tables, APIs, Excel imports, forms, and S3 filenames. Institutional identity verification relies exclusively on **APAAR ID** (`apaar_id` + `apaar_id_hash`), **UDISE PEN** (`udise_pen`), and boolean/timestamp verification flags (`apaar_verified_at`, `udise_pen_verified_at`).
- **Sensitive Demographic Classification:** `social_category` (General/SC/ST/OBC/EWS), `bpl_status` (Below Poverty Line flag), and `blood_group` are strictly **optional, purpose-based, and access-restricted** fields:
  - Admissions and portals must allow submission without populating them.
  - Capture requires stated statutory/safety purpose (e.g., scholarship/UDISE+ reporting or emergency medical response).
  - Visibility is locked exclusively to explicitly authorized roles (see [`docs/05-role-permission-matrix.md`](05-role-permission-matrix.md)).
- **Encryption & Blind Indexing:** `apaar_id`, `pan_number`, `bank_account_number`, `ifsc_code`, and staff salary values use Laravel `encrypted` casts. Where lookup or uniqueness is required (`apaar_id_hash`, `pan_number_hash`), compute a deterministic **HMAC-SHA256 blind index**.
- **UI Masking & Reveal Logging:** Masked by default in all tables/views; clicking **"View Full"** checks role permission and appends a hash-chained `AuditLog` entry.
- **Zero PII in Logs:** Application logs, exception stack traces, Horizon failed-job payloads, and `/health` diagnostics must scrub phone numbers, addresses, emails, tokens, APAAR, PAN, and bank details.

### 4.2 DPDP Act 2023 & DPDP Rules 2025 Compliance Architecture
- **Explicit Legal Role Separation:**
  - **Educational Institution = Data Fiduciary:** Determines purpose and means of processing student/guardian/staff data, owns institutional notices, and grants/verifies parental consent.
  - **ERP Platform Provider = Data Processor:** Processes tenant data strictly on the institution's documented instructions governed by a signed **Data Processing Agreement (DPA)**. Platform `Super Admin` has zero routine read access to tenant PII.
- **Regulatory Timeline Alignment:**
  - **13 November 2025:** DPDP Rules 2025 notified.
  - **13 November 2026:** Consent Manager framework provisions commenced. Platform architecture maintains `parental_consents` (ordinary institutional/parental consent ledger) **architecturally distinct** from future statutory DPDP Consent Manager integration endpoints (Stage 15).
  - **13 May 2027:** Full Data Fiduciary operational obligations take legal effect (Section 9 verifiable parental consent for children under 18, clear itemized privacy notices in English/Hindi/regional languages, reasonable security safeguards, breach notification within regulatory windows, and Data Principal rights of access, correction, erasure, and grievance redressal).
- **Mandatory Retention & Erasure Guard:** Statutory records (Financial `LedgerEntry` / `FeeReceipt`, `ScholarRegisterNumber`, issued TCs) are preserved per Indian statutory retention periods while non-essential personal contact/marketing data supports scheduled anonymization/erasure upon verified Data Principal request and legal review (Stage 15).

---

## 5. Master Platform Acceptance Criteria

1. **Mode Parity:** Booting the application with `TENANCY_MODE=saas` and `TENANCY_MODE=standalone` executes identical module services, policies, and audit trails without code branching forks.
2. **Isolation Gate:** Automated PestPHP tests confirm zero cross-tenant leakage across Tenant DB queries, Redis cache keys, `Bus::batch` jobs, and `tenants/{tenant_id}/...` S3 paths.
3. **Monetary Integrity:** Schema and code static checks confirm zero `FLOAT`/`DOUBLE` or non-paisa decimal currency columns; every ledger journal balances (`SUM(debit_paisa) === SUM(credit_paisa)`).
4. **Dual Control & Audit Chain:** Maker cannot self-approve any `ApprovalRequest`; mutating or deleting an `audit_logs` row breaks SHA-256 chain verification immediately.
5. **Privacy Gate:** Automated test scans verify zero `aadhaar` columns/endpoints, zero unmasked PII in logs/offline IndexedDB payloads, and mandatory audit entries on every "View Full" PII reveal.
6. **Communication Cost Guard:** When `MessageCreditLedger` balance is `0`, WhatsApp and DLT SMS dispatches halt automatically while Push notifications and in-app notices continue functioning.

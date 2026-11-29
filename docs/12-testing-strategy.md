# Indian Education ERP — Testing Strategy, Quality Gates & Load Benchmarks

**Document Stage:** Stage 3 (Pre-Code Verification & Quality Gate Specification)  
**Canonical Conventions:** [`docs/00-glossary-and-conventions.md`](00-glossary-and-conventions.md) · [`docs/00-product-vision.md`](00-product-vision.md)  
**Related Specs:** [`docs/08-tenant-architecture.md`](08-tenant-architecture.md) · [`docs/09-security-architecture.md`](09-security-architecture.md)

---

## 1. Mandatory Quality Gates (Every Stage 4+ PR & Milestone)

No Stage 4+ task or pull request is complete until all three commands execute locally and in GitHub Actions CI with **zero failures and zero unapproved baseline suppressions**:

| Gate | Exact Command | Pass Criteria |
| :--- | :--- | :--- |
| **Test Suite (PestPHP)** | `php artisan test` | 100% pass across Unit, Feature, API, Architecture (`tests/Arch/`), and Cross-Tenant Isolation (`tests/Feature/Tenancy/`) suites; zero skipped assertions. |
| **Static Analysis (Larastan)** | `./vendor/bin/phpstan analyse` | **Level 6+** across `app/` and `database/` with zero errors and no broad ignored baseline entries masking type bugs. |
| **Code Formatting (Laravel Pint)** | `./vendor/bin/pint --test` | 100% PSR-12 / Laravel preset compliance. |

### 1.1 Pest Architecture Tests (`tests/Arch/`)
Automated architecture rules executed inside `php artisan test`:
1. **PSR-4 Module Boundaries:** Models in `App\Modules\{A}\Models` are never imported directly inside `App\Modules\{B}\Actions` or `Services` (only DTOs, Interfaces, and Events cross module boundaries).
2. **Strict Connection Inheritance:** All models inside `App\Modules\Platform\Models\Central\*` / Central IAM extend `CentralModel` (`CentralConnection`); all Tenant models extend `TenantModel` (`TenantConnection`).
3. **Zero `tenant_id` in Tenant Migrations:** Scans `database/migrations/tenant/*.php` ensuring zero `tenant_id` column definitions.
4. **Strict Monetary & Decimal Discipline:** Scans migrations and models ensuring zero `float()`, `double()`, or `decimal()` money columns (currency uses `bigInteger('*_paisa')` or `text('encrypted_*_paisa')` via `EncryptedPaisaCast`; `decimal(..., 5, 2)` allowed only for marks/percentages/attendance/credits).
5. **Zero Raw Aadhaar & No DomPDF:** Fails if any migration, FormRequest, or code file introduces `aadhaar_number` / `aadhar` storage or `barryvdh/laravel-dompdf`.

---

## 2. Mandatory Cross-Tenant Isolation Suite (`tests/Feature/Tenancy/`)

Every release and tenancy/auth/storage PR must pass these isolation invariants using two provisioned test tenants (**Tenant A** and **Tenant B**):

| Test ID | Isolation Layer | Verification Scenario & Expected Result |
| :--- | :--- | :--- |
| **TEN-01** | **MySQL Database** | Authenticated user/API token from Tenant A requesting Tenant B's `student_id`, `fee_invoice_id`, or `fee_receipt_id` (even via identical sequential integer ID `1`) receives `404` or sees Tenant A's record only—never Tenant B's row. |
| **TEN-02** | **Auth Guards & Cookies** | Central `platform` session (`erp_central_session`) is rejected on Tenant panels (`/admin`, `/principal`, `/accounts`, `/teacher`); Tenant `web` session (`erp_tenant_session`) is rejected on `/platform`; Tenant A Sanctum token returns `401` on Tenant B's domain. |
| **TEN-03** | **Redis Cache & RBAC** | Writing cache keys or mutating Spatie `roles`/`permissions` in Tenant A (`tenant:{a}:...`) does not alter Tenant B's cache reads or permission checks (`tenant:{b}:...`). |
| **TEN-04** | **Queues & `Bus::batch`** | A batch job dispatched in Tenant A executes inside Tenant A's DB (`QueueTenancyBootstrapper`), restoring exact `tenant_id` across chunk retries without leaking rows into Tenant B. |
| **TEN-05** | **S3 Paths & Signed URLs** | Files uploaded under Tenant A resolve exclusively inside `tenants/{tenant_a}/...`; Tenant A endpoints refuse to sign or stream `tenants/{tenant_b}/...` keys. |
| **TEN-06** | **Incoming Webhooks** | Payment or WhatsApp webhook payload signed with Tenant A's `encrypted_webhook_secret` targeting Tenant B's webhook route returns `401/403` before opening Tenant B's database. |
| **TEN-07** | **`TENANCY_MODE=standalone`** | Booting test kernel with `TENANCY_MODE=standalone` executes identical `TenantConnection`, policies, and audit trails without skipping tenant checks. |

---

## 3. Critical Domain & Security Test Matrix

| Domain | Mandatory Test Coverage |
| :--- | :--- |
| **Resumable Migration Runner (Stage 4)** | Simulates a DDL failure on Tenant B during a 3-tenant migration batch; verifies Tenant A stays `completed`, Tenant B logs `failed` in `tenant_migration_runs`, Tenant C finishes, and `--resume` repairs Tenant B cleanly. Verifies every tenant migration passes `up()` → `down()` → `up()`. |
| **Maker-Checker & Audit Chain (Stage 5)** | Self-approval attempt (`maker_user_id === checker_user_id`) fails at both `ApprovalEngineService` and MySQL `CHECK` constraint; tampering with any `audit_logs` payload or deleting a row fails `audit:verify-chain`; every `PiiRevealService` "View Full" call writes an `audit_logs` row. |
| **Excel Importer & Certificates (Stage 7)** | Rejects files containing `aadhaar_number` columns; neutralizes/flags `=CMD\|...`, `+`, `-`, `@` formula payloads; dry-run validates 2,000 rows in `≤ 15 s`; TC issuance blocks if `balance_paisa > 0` unless Principal Maker-Checker waiver is approved; Student state machine rejects invalid transitions. |
| **Offline Attendance PWA (Stage 8)** | `/api/v1/attendance/offline-roster` asserts zero phone/email/address/APAAR fields; duplicate `client_sync_id` returns `already_synced`; finalized server `AttendanceSession` rejects conflicting offline marks into `rejected_conflicts`; `401/419` preserves IndexedDB queue (Playwright E2E); explicit logout wipes IndexedDB; Service Worker caches zero `/api/v1/*` or HTML responses. |
| **Double-Entry Finance & Reconciliation (Stage 9)** | Every financial action produces a `ledger_transactions` header with `SUM(debit_paisa) === SUM(credit_paisa)` and single-sided legs; SQL `UPDATE`/`DELETE` on `fee_receipts`/`ledger_transactions`/`ledger_entries` fails; multi-child sibling checkout splits receipts atomically; concurrent duplicate webhooks post exactly once (`idempotency_key`); overpayment creates `reconciliation_exceptions`; cheque bounce & Maker-Checker reversals post offsetting `reversal_entries`; Tally XML/Excel sums match `counter_closing_reports` to the exact paisa. |
| **LMS, Bilingual PDFs & Comms (Stages 10–12)** | S3 upload blocks `.exe`/`.php`/`.svg`; changing `GradingScale` bands recalculates grades with zero code edits; post-lock marks modification flags `stale_regeneration_required`; Chromium/Browsershot renders Hindi Devanagari report card PDFs cleanly (`Noto Sans Devanagari`); Consent-aware router skips unconsented channels and halts WhatsApp/DLT SMS when `message_credit_ledgers` reaches `0`. |
| **Zero-PII Logs & Blind Indexes** | Forces validation errors, failed jobs, and exceptions containing phone/email/PAN/APAAR/salary inputs and asserts `laravel.log` and `failed_jobs` payloads contain redacted placeholders only; verifies `apaar_id_hash` and `pan_number_hash` uniqueness and key-rotation re-indexing. |

---

## 4. Realistic Indian `TenantDemoSeeder` Specification

Every feature module implemented from Stage 6 onward MUST extend `Database\Seeders\TenantDemoSeeder` (invokable in one command after provisioning a demo tenant) so end-to-end workflows can be tested immediately in browser and CI:

- **Institution & Campuses:** *Vidya Bharati Public School* (`vidya.erp.test`) with 2 `Campus`es: **Main Campus (`MAIN`)** and **Junior Wing (`JUNIOR`)**.
- **Academic Configuration:** Boards (`CBSE`, `ICSE`), configurable `AcademicSession` `2026-27` (`2026-04-01` to `2027-03-31`) with `Term 1` and `Term 2`, `AcademicUnit`s (Nursery–Class 12), Sections (`A`, `B`), Subjects + `SubjectGroup`s (including Class 11–12 PCM & Commerce streams mapped via `subject_enrollments`), CBSE 9-point `GradingScale`, and `AcademicCalendarEvent`s (Diwali/Holi holidays, PTM, Half-Yearly Exam window).
- **Users, Students, Guardians & Staff:**
  - Seeded accounts for every Tenant role (`school_admin`, `principal`, `academic_coordinator`, `accountant`, `class_teacher`, `subject_teacher`, `guardian`, `student`) with documented local demo credentials.
  - 30+ realistic Indian `Student` records with `AdmissionNumber`, `sr_number`, `student_enrollments`, encrypted `apaar_id` + `apaar_id_hash`, `udise_pen`, optional restricted sample tags, and linked `Guardian`s including **at least 3 multi-child sibling families** (e.g., *Sharma Family* with children in Class 4-A and Class 9-B) for testing sibling checkout.
  - 8+ `StaffMember`s with encrypted PAN/bank details and `EncryptedPaisaCast` salaries in `TEXT` columns.
- **Operational Seed Data:** Active `TimetableSlot`s, sample `AttendanceSession`s (including 1 finalized session for Server-Wins testing), `FeeHead`s/`FeeStructure`s/`FeeInvoice`s/`FeeReceipt`s with balanced `ledger_transactions`/`ledger_entries`, 1 open `ReconciliationException`, 1 pending `ApprovalRequest`, sample `HomeworkAssignment`s, `Exam` + `MarksEntry` rows, `parental_consents`, and Stage 12 `MessageCreditLedger` initial balance (`500` credits).

---

## 5. Stage 17 Load, Concurrency & Disaster Recovery Benchmarks

Before production release, execute k6 / Locust load scripts and live recovery drills against a staging clone matching the baseline **2 vCPU / 8 GB RAM** VPS profile:

| Benchmark Scenario | Load Profile | Acceptance Threshold |
| :--- | :--- | :--- |
| **Normal School Hours** | 150 concurrent virtual users (staff + parents) over 15 min | **p95 ≤ 300 ms**, **p99 ≤ 600 ms**, 0% 5xx |
| **Result-Day / Circular Peak** | **800 active user sessions** over a 5-min window (**~50–80 req/sec peak**) fetching pre-generated signed S3 PDFs | **p95 ≤ 800 ms**, 0% 5xx, PHP-FPM memory flat |
| **Morning Attendance Spike** | 150 attendance submissions/min (web + `/api/v1/attendance/offline-sync` bursts) | **p95 ≤ 400 ms**, 0 duplicate/lost records |
| **Fee Cutoff & Webhooks** | 50 concurrent checkouts/min + 100 signed webhooks/min (including duplicate replays) | Webhook ack **< 500 ms**, 0 double-posted receipts, balanced trial balance |
| **2,000-Row Excel Import** | Full 2,000-student `.xlsx` dry-run + `Bus::batch` commit | Dry-run **≤ 15 s**, Commit **≤ 60 s** |
| **2,000-PDF Bilingual Batch** | 2,000 bilingual English/Hindi report cards via Chromium/Browsershot `Bus::batch` | Full completion **≤ 15 minutes** on 2 vCPU / 8 GB RAM |
| **Backup & Restore Drill** | Full Central + Tenant DB backup + S3/WORM restore to clean VPS | **RPO ≤ 24 h**, **RTO ≤ 2 h**, `audit:verify-chain` passes 100% |

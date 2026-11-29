# Indian Education ERP — System Architecture

**Document Stage:** Stage 2 (Critical Architecture & Design Gate)  
**Canonical Terminology:** [`docs/00-glossary-and-conventions.md`](00-glossary-and-conventions.md)  
**Related ADRs:** [`ADR-001`](adr/001-modular-monolith-and-filament.md) · [`ADR-002`](adr/002-db-per-tenant-and-standalone-mode.md)

---

## 1. High-Level Runtime & Component Topology

The platform deploys as a unified **Laravel 13 Modular Monolith** engineered to serve 2,000-student institutions smoothly on a baseline **2 vCPU / 8 GB RAM** Linux VPS (Nginx/Caddy + PHP 8.3+ FPM + MySQL 8.4 LTS + Redis + Supervisor/Horizon + S3-compatible object storage).

```mermaid
flowchart LR
    subgraph Clients["Client Surfaces"]
        BO["Back-Office Browser<br/>(FilamentPHP v5 Panels)"]
        PWA["Parent / Student / Teacher PWA<br/>(Livewire v4 + Alpine.js + IndexedDB)"]
        GW["External Gateways<br/>(UPI/PG, WhatsApp Cloud API, TRAI DLT SMS)"]
    end

    subgraph Edge["Web & Reverse Proxy"]
        Web["Nginx / Caddy<br/>(TLS, Rate Limit, Static Assets)"]
    end

    subgraph App["Laravel 13 Modular Monolith (TENANCY_MODE=saas|standalone)"]
        Tenancy["stancl/tenancy v3.x Middleware<br/>& Auth Guard Isolation (platform vs web/sanctum)"]
        Panels["Thin UI / Transport Layer<br/>(Filament Resources, Livewire Components, REST API /api/v1)"]
        Modules["Pure PSR-4 Domain Modules (app/Modules/*)<br/>(Actions, Services, Events, Listeners, Policies, DTOs)"]
        Workers["Queue Workers (Bus::batch)<br/>Windows: queue:work | Linux: Horizon + Supervisor"]
    end

    subgraph Data["Isolated Persistence & Storage"]
        CentralDB[("MySQL 8.4 LTS<br/>Central Control DB")]
        TenantDB[("MySQL 8.4 LTS<br/>Per-Institution Tenant DB")]
        Redis[("Redis<br/>Prefixed Cache, Sessions, Queues")]
        S3[("S3-Compatible Object Storage<br/>tenants/{tenant_id}/... + Signed URLs")]
    end

    BO --> Web
    PWA --> Web
    GW --> Web
    Web --> Tenancy
    Tenancy --> Panels
    Panels --> Modules
    Modules --> CentralDB
    Modules --> TenantDB
    Modules --> Redis
    Modules --> S3
    Modules --> Workers
    Workers --> TenantDB
    Workers --> S3
    Workers --> GW
```

---

## 2. Modular Monolith Architecture (Pure PSR-4 `app/Modules/`)

Per [`docs/04-module-hierarchy.md`](04-module-hierarchy.md) and [`ADR-001`](adr/001-modular-monolith-and-filament.md), domain code is strictly organized without third-party module loader packages (`nwidart/laravel-modules` is prohibited):

### 2.1 Directory Layout & ServiceProvider Registration
- Each of the 15 domain modules resides in `app/Modules/{ModuleName}/` (`Platform`, `IAM`, `Student`, `Staff`, `Academic`, `TimetableAttendance`, `Finance`, `LMS`, `Examination`, `Communication`, plus Stage 13–14 modules).
- Each module exposes `app/Modules/{ModuleName}/Providers/{ModuleName}ServiceProvider.php` registered explicitly in `bootstrap/providers.php`. The provider binds Service interfaces, registers module Event Listeners, registers Spatie/Eloquent Policies, and loads module migrations/views if applicable.

### 2.2 Thin Transport & Presentation Layer
- **FilamentPHP v5 Panels (`app/Filament/`):**
  - **Central Panel:** `SuperAdmin` (`->authGuard('platform')`, central domain only).
  - **Tenant Panels:** `SchoolAdmin`, `Principal`, `Accountant`, `Teacher` (`->authGuard('web')`, tenant domains only; future Stage 14 College panels follow the exact same pattern).
  - Filament Resources, RelationManagers, and Pages contain **no business logic, raw ledger SQL, or cross-module table writes**. Form submissions and table actions delegate directly to `App\Modules\*\Actions\*` or `Services\*`.
- **Custom Livewire v4 + Tailwind v4.1+ + Alpine.js PWA (`app/Livewire/` & `resources/`):**
  - Powers Parent/Guardian Portal, Student Portal, and Teacher Mobile Offline Attendance PWA.
  - IndexedDB offline persistence (`OfflineSyncBatch`) communicates exclusively through `/api/v1/attendance/offline-*` endpoints using `client_sync_id` UUIDs.
- **REST API Controllers (`app/Http/Controllers/Api/V1/`):**
  - Thin request-validation controllers (`FormRequest` + `Sanctum` middleware) delegating to Module Actions and returning standardized DTO/Resource JSON envelopes (`snake_case`, integer `*_paisa`).

### 2.3 Transactional Boundaries vs. Asynchronous Events
- **Synchronous `DB::transaction()` (Service/Action Interfaces):** Whenever a multi-module operation requires immediate ACID consistency—such as admitting a student (`Student` + `Academic` `subject_enrollments` + `Finance` `FeeInvoice`/`ledger_transactions`), TC dues settlement (`Student` + `Finance`), Session Rollover, or Maker-Checker approval execution (`IAM` + target module)—the orchestrating Action opens `DB::connection('tenant')->transaction(...)` and invokes explicit Service interfaces.
- **Asynchronous Side Effects (`Laravel Events & Listeners`):** Independent notifications (`FeeReceiptPosted`, `AttendanceAbsenteeDetected`, `ExamResultsPublished`, `CircularPublished`, `SensitivePiiRevealed`) emit immutable past-tense Event objects queued on Redis after transaction commit (`ShouldDispatchAfterCommit`) so failed notification providers never roll back financial or academic records.

---

## 3. Background Processing & SLA Engineering

Designed to meet all [`docs/00-product-vision.md`](00-product-vision.md) SLAs on a baseline **2 vCPU / 8 GB RAM** VPS:

| Workload | Architectural Strategy | SLA Target |
| :--- | :--- | :--- |
| **Result-Day Concurrency (800 Active Sessions / 5-min window; ~50–80 req/sec peak)** | Report cards are **never generated on demand**. Published PDFs reside in S3 (`tenants/{tenant_id}/report-cards/`) and download via short-lived pre-signed URLs directly from object storage, keeping PHP-FPM free for lightweight metadata requests and Redis-cached portal views. | **p95 ≤ 800 ms**, 0% 5xx |
| **2,000-Row Excel Import** | Step 1 runs streaming read validation + formula-injection neutralization (`=`, `+`, `-`, `@`, `\t`, `\r`) + duplicate blind-index checks in memory/temp tables without committing (`Dry-Run`). Step 2 dispatches chunked `Bus::batch` jobs (e.g., 200 rows/job) wrapping per-chunk `DB::transaction()` commits. | **≤ 15 s** Dry-Run + **≤ 60 s** Commit |
| **2,000-PDF Report Card Batch** | `DispatchReportCardBatchAction` creates a `report_card_batches` tracker and dispatches `Bus::batch` jobs of 50 students/chunk with bilingual UTF-8 Devanagari/English PDF rendering, uploading to tenant S3 and updating atomic progress counters with per-chunk retry isolation. | **≤ 15 minutes** on 2 vCPU / 8 GB RAM VPS |
| **Fee Checkout & Webhooks** | Webhooks verify signature and `idempotency_key` synchronously, return `< 500 ms` HTTP `200`/`202`, and execute ledger posting transactionally (inline or immediate high-priority queue with `Bus::chain` lock) + scheduled 5-min reconciliation poller for `pending` timeouts. | **50 checkouts/min** + **100 webhooks/min** |

### Queue Parity (Windows Local vs. Linux VPS)
- **Windows Local Development:** Uses `php artisan queue:work redis --queue=high,default,notifications` (or `database` fallback if WSL2 Redis isn't started) running identical `Bus::batch` job classes.
- **Linux VPS Production:** Runs **Supervisor + Laravel Horizon** configured with balanced pools (`high` for webhooks/OTP/sync, `default` for PDF/Excel batches, `notifications` for Push/WhatsApp/DLT SMS) respecting tenant context restoration via `QueueTenancyBootstrapper`.

---

## 4. Resumable Tenant-Wise Migration Runner (MySQL 8.4 DDL Safety)

### 4.1 Why Standard Transactional Rollback Fails on MySQL 8.4 DDL
MySQL 8.4 LTS DDL statements (`CREATE TABLE`, `ALTER TABLE`, `DROP TABLE`, `CREATE INDEX`) trigger **implicit commits**. Wrapping a migration file inside `DB::transaction()` provides zero rollback guarantee if the second DDL statement in a batch fails, and leaving a multi-tenant rollout halted halfway across 50 tenants risks severe schema drift.

### 4.2 Runner Architecture
1. **Central Tracking Table (`tenant_migration_runs` in Central DB):** Tracks `batch_uuid`, `tenant_id`, `migration_name`, `status` (`pending | running | completed | failed | rolled_back`), `error_message` (PII-free), `started_at`, `completed_at`, and `attempt_count`.
2. **One-Tenant-at-a-Time Isolation:** A dedicated Artisan command (`php artisan tenants:migrate-resumable`) iterates active tenants sequentially (or controlled shards), checkpoints each migration per tenant, catches failures cleanly without aborting unaffected tenants, logs sanitized SQL error details, and exits non-zero if any tenant failed.
3. **Resume-from-Failure:** Re-running with `--resume` or `--batch={uuid}` skips already-`completed` tenants/migrations and retries strictly from the failed checkpoint.
4. **Mandatory Explicit `down()` Methods:** Every tenant migration file MUST implement and pass automated `up()` → `down()` → `up()` PestPHP verification in CI before merging.

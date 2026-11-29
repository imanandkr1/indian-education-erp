# Indian Education ERP

A commercial-grade, audit-ready, tamper-evident, and privacy-first ERP platform for **Indian K–12 Schools (Release 1 MVP)** and **Colleges & Universities (Release 3)**—built on one unified codebase supporting both multi-tenant SaaS and dedicated standalone deployments (`TENANCY_MODE=saas|standalone`).

> [!IMPORTANT]
> **Current Phase Lock:** **Stage 0 + Stage 1 (Product Discovery, Naming Glossary & Complete PRDs — Docs-Only)**.  
> Application code, database migrations, Composer packages, and deployment scripts are strictly prohibited until Stage 0–3 design gates are reviewed and approved per [`AGENTS.md`](AGENTS.md).

---

## Current Milestone Status

- **Active Roadmap Baseline:** [`docs/14-development-roadmap-v1.2.md`](docs/14-development-roadmap-v1.2.md)
- **Active Stage:** **Stage 0 + Stage 1 (Docs-Only Blueprint Drafted — Pending Review & Approval)**
- **Pilot Target:** 2,000 enrolled students per institution calibrated on baseline **2 vCPU / 8 GB RAM** VPS hardware

---

## Locked Technology Stack

| Layer | Locked Choice |
| :--- | :--- |
| **Backend & Architecture** | Laravel 13 · PHP 8.3+ · Modular Monolith (Pure PSR-4 `app/Modules/`) |
| **Database & Tenancy** | MySQL 8.4 LTS · `stancl/tenancy` v3.x (`CentralConnection` + per-institution `TenantConnection` + `campus_id`) |
| **Back-Office UI** | FilamentPHP v5 · Livewire v4 · Tailwind CSS v4.1+ |
| **Parent / Student / Teacher PWA** | Custom Livewire v4 · Tailwind CSS v4.1+ · Alpine.js + IndexedDB Offline Queue |
| **Queues & Caching** | Redis + `Bus::batch` (`php artisan queue:work` local Windows / Laravel Horizon Linux VPS) |
| **Storage & Auth** | Tenant-isolated S3 (`tenants/{tenant_id}/...`) · Sanctum · Spatie Permission |
| **Quality Gates** | PestPHP (with mandatory cross-tenant isolation tests) · Larastan Level 6+ · Laravel Pint |

---

## Non-Negotiable Core Guardrails

1. **Strict Tenancy Separation:** Database-per-Institution (`CentralConnection` vs. `TenantConnection`), multi-campus isolation via `campus_id`, zero `tenant_id` columns inside Tenant DBs, and identical execution under `TENANCY_MODE=saas|standalone`.
2. **Double-Entry Financial Integrity:** All money stored strictly as **`BIGINT` in paisa (`*_paisa`)** (`DECIMAL(5,2)` reserved strictly for marks, percentages, attendance rates, and credits). Posted `FeeReceipt` and `LedgerEntry` rows are append-only; corrections require Maker-Checker `ReversalEntry` / `CreditNote` postings.
3. **Privacy & DPDP Readiness:** **Zero raw 12-digit Aadhaar storage** (APAAR ID + UDISE PEN instead), `encrypted` casts + HMAC-SHA256 blind indexes (`*_hash`), optional purpose-based access-restricted fields (`social_category`, `bpl_status`, `blood_group`), masked UI with SHA-256 audited "View Full" reveals, and zero PII in logs or offline IndexedDB.
4. **Resilient Offline Attendance & Tamper-Evident Audit:** Minimal offline IndexedDB payload, UUID `client_sync_id`, Server-Wins conflict resolution, `401/419` queue preservation, and SHA-256 hash-chained `audit_logs`.

---

## Documentation Index

### Governance & Roadmaps
- [`AGENTS.md`](AGENTS.md) — Engineering rules, architectural guardrails, and 7-step execution protocol
- [`docs/14-development-roadmap-v1.2.md`](docs/14-development-roadmap-v1.2.md) — **Active Locked Roadmap (Stages 0–18)**
- [`docs/14-development-roadmap-v1.1.md`](docs/14-development-roadmap-v1.1.md) — Historical baseline *(read-only)*

### Stage 0 — Product Discovery, Glossary & SLAs
- [`docs/00-product-vision.md`](docs/00-product-vision.md) — Vision, target segments, user personas, MVP boundaries, and 2,000-student pilot SLAs
- [`docs/00-glossary-and-conventions.md`](docs/00-glossary-and-conventions.md) — Canonical naming dictionary, `BIGINT` `*_paisa` lock, `DECIMAL(5,2)` rule, and code/API conventions

### Stage 1 — Product Requirements, Module Boundaries & RBAC
- [`docs/01-master-prd.md`](docs/01-master-prd.md) — Platform requirements, SaaS/Standalone parity, Maker-Checker, SHA-256 audit, communication fallback, and DPDP governance
- [`docs/02-school-prd.md`](docs/02-school-prd.md) — Release 1 School ERP workflows (Stages 6–12), 8 mandatory exception workflows, field privacy matrix, and acceptance criteria
- [`docs/03-college-prd.md`](docs/03-college-prd.md) — Day-1 College Schema Compatibility Rules *(full College PRD deferred to Stage 14)*
- [`docs/04-module-hierarchy.md`](docs/04-module-hierarchy.md) — 15-module PSR-4 domain ownership, transactional interfaces vs. Laravel Events, and zero-cross-table-mutation rules
- [`docs/05-role-permission-matrix.md`](docs/05-role-permission-matrix.md) — Granular RBAC matrix (10 roles), Maker-Checker approval rules, and Sensitive PII "View Full" controls

### Upcoming Documentation Stages *(Not Yet Created)*
- **Stage 2:** `06-system-architecture.md`, `07-database-erd.md`, `08-tenant-architecture.md`, `09-security-architecture.md`, `10-api-documentation.md`, `docs/adr/*`
- **Stage 3:** `11-ui-ux-guidelines.md`, screen inventory, and component design system
- **Stage 4+:** `12-testing-strategy.md`, `13-deployment-guide.md`, and application implementation

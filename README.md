# Indian Education ERP

A commercial-grade, audit-ready, tamper-evident, and privacy-first ERP platform for **Indian K–12 Schools (Release 1 MVP)** and **Colleges & Universities (Release 3)**—built on one unified codebase supporting both multi-tenant SaaS and dedicated standalone deployments (`TENANCY_MODE=saas|standalone`).

> [!IMPORTANT]
> **Current Phase Lock:** **Stage 6 Complete ✅ — Ready for Stage 7 Approval** (`AGENTS.md`).  
> Stage 6 `app/Modules/Academic/` PSR-4 module (`Board`, `AcademicSession`, `Term`, `AcademicUnit`, `Section`, `Subject`, `SubjectGroup`, `GradingScale`, `PromotionRule`, `AcademicCalendarEvent`, `AcademicPeriodLock`), Filament v5 `/admin` Academic Setup resources scoped via `ActiveCampusContext`, Maker-Checker period unlock (`UnlockAcademicPeriodApprovalHandler`), `GET /api/v1/calendar/events`, and Stage 6 `TenantDemoSeeder` (idempotent CBSE school config) are verified. Stage 7+ implementation remains locked pending explicit plan approval.

---

## Current Milestone Status

- **Active Roadmap Baseline:** [`docs/14-development-roadmap-v1.2.md`](docs/14-development-roadmap-v1.2.md) (Stages 0–6 Approved/Complete ✅ — `7 / 19`)
- **Next Stage:** **Stage 7 (Student, Parent, Staff & Lifecycle Management)** *(awaiting plan approval)*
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
2. **Double-Entry Financial Integrity:** All unencrypted money stored strictly as signed **`BIGINT` in paisa (`*_paisa`)** (encrypted salary PII uses `TEXT` via custom encrypted-paisa cast; `DECIMAL(5,2)` reserved strictly for marks, percentages, attendance rates, and credits). Posted `FeeReceipt` and `ledger_transactions`/`ledger_entries` rows are append-only; corrections require Maker-Checker `ReversalEntry` / `CreditNote` postings.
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

### Stage 2 — System Architecture, Database ERD, Tenancy, Security, API & ADRs
- [`docs/06-system-architecture.md`](docs/06-system-architecture.md) — Runtime topology, pure PSR-4 `app/Modules/`, `Bus::batch` queues, and Resumable Tenant Migration Runner
- [`docs/07-database-erd.md`](docs/07-database-erd.md) — Complete MySQL 8.4 LTS schema for Central Control DB and Tenant Institution DBs with Mermaid ERDs
- [`docs/08-tenant-architecture.md`](docs/08-tenant-architecture.md) — `stancl/tenancy` v3.x isolation, `TENANCY_MODE=saas|standalone`, webhook tenant routing, and guard separation
- [`docs/09-security-architecture.md`](docs/09-security-architecture.md) — Auth guards, HMAC-SHA256 blind indexes, SHA-256 hash-chained `audit_logs`, and DPDP 2027 compliance
- [`docs/10-api-documentation.md`](docs/10-api-documentation.md) — REST `/api/v1` contracts: Auth, Offline Attendance Sync (`client_sync_id`), Sibling Checkout, Webhooks, and PWA endpoints
- [`docs/adr/001-modular-monolith-and-filament.md`](docs/adr/001-modular-monolith-and-filament.md) — ADR 001: Pure PSR-4 Modular Monolith & Filament v5 + Livewire v4 PWA
- [`docs/adr/002-db-per-tenant-and-standalone-mode.md`](docs/adr/002-db-per-tenant-and-standalone-mode.md) — ADR 002: Database-per-Institution Tenancy & Unified Standalone Mode
- [`docs/adr/003-double-entry-ledger-and-reconciliation.md`](docs/adr/003-double-entry-ledger-and-reconciliation.md) — ADR 003: Append-Only Double-Entry Ledger (`BIGINT` `*_paisa`) & Reconciliation Engine
- [`docs/adr/004-dpdp-privacy-and-zero-aadhaar-storage.md`](docs/adr/004-dpdp-privacy-and-zero-aadhaar-storage.md) — ADR 004: Zero Raw Aadhaar Storage, Blind-Indexed PII & DPDP Governance

### Stage 3 — UI/UX Design System, Testing Strategy & Deployment Runbooks
- [`docs/11-ui-ux-guidelines.md`](docs/11-ui-ux-guidelines.md) — FilamentPHP v5 multi-panel architecture, Livewire v4 PWA design system, screen inventory, non-PII Service Worker rules, and Headless Chromium Hindi PDF lock
- [`docs/12-testing-strategy.md`](docs/12-testing-strategy.md) — Automated quality gates (PestPHP, Larastan L6+, Pint), cross-tenant isolation suite, Indian `TenantDemoSeeder` spec, and Stage 17 load/DR benchmarks
- [`docs/13-deployment-guide.md`](docs/13-deployment-guide.md) — Windows local setup, safe Stage 4 Laravel 13 bootstrap procedure, Linux VPS (2 vCPU / 8 GB RAM) production setup, and backup/DR SOP

### Latest Completed Milestones *(Stage 6 — Complete ✅)*
- **Stage 6:** `Academic` PSR-4 module (`boards`, `academic_sessions`, `terms`, `academic_units`, `sections`, `subjects`, `subject_groups`, `subject_group_items`, `grading_scales`, `grading_scale_bands`, `promotion_rules`, `academic_calendar_events`, `academic_period_locks`), zero-float `GradingScaleService`, acyclic `AcademicUnit` DAG check, duplicate-lock & Maker-Checker unlock integration, 10 Filament v5 `/admin` Academic Setup resources with `ActiveCampusContext` scoping, read-only `GET /api/v1/calendar/events`, idempotent Stage 6 `TenantDemoSeeder`, and Academic PestPHP suites.
- **Stage 5:** Central Control DB & Tenant schemas, `Platform` & `IAM` PSR-4 modules, isolated Filament v5 `/platform` (`erp_central_session`) & `/admin` (`erp_tenant_session`) panels with `CampusSwitcher`, dual-plane RBAC (`PlatformRole`/`TenantRole`), SHA-256 hash-chained audit logs (`erp:audit-verify`), Maker-Checker engine, `BlindIndexService`/`PiiRevealService`, Break-Glass token governance, Sanctum API v1 auth/2FA, Webhook tenant resolver, Stage 5 `TenantDemoSeeder`, and Pest `TEN-01`–`TEN-07` cross-tenant isolation suite.
- **Stage 4:** Laravel 13 application foundation, `TENANCY_MODE=saas|standalone` configuration, CI/CD (`.github/workflows/ci.yml`), Resumable Tenant-wise Migration Runner (`erp:tenants-migrate`), `/api/health`, PII-scrubbed logging, and quality gates (`PestPHP`, `Larastan L6+`, `Laravel Pint`).

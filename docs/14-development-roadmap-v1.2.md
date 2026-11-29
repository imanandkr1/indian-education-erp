# INDIAN EDUCATION ERP
**Master Development Roadmap — Version 1.2 (Active Locked Baseline)**

* **Status:** Active Locked Baseline (Supersedes `docs/14-development-roadmap-v1.1.md`, which is preserved for historical traceability)
* **Product Vision:** Build a commercial-grade, audit-ready, tamper-evident, secure, and scalable ERP platform for Indian educational institutions — from K–12 schools to colleges and universities — deployable as both a multi-tenant SaaS platform and a standalone single-institution installation from one unified codebase.
* **Development Environment:** Google Antigravity
* **Architecture:** Modular Monolith (Pure PSR-4 `app/Modules/`) with Hybrid Service/Action + Event-Driven Boundaries
* **Initial Pilot Capacity Target:** 2,000 enrolled students per institution (exact concurrent-user and throughput SLAs locked in Stage 0)

---

## 1. Final Locked Product & Technical Decisions

| Item | Final Locked Decision | Rationale |
| :--- | :--- | :--- |
| **Product** | Indian Education ERP | Complete institutional management system |
| **Initial Release** | School ERP (MVP) | Fastest path to real pilot adoption and revenue |
| **Future Release** | College & University ERP | Schema compatibility retained from Day 1; full PRD & build deferred to Stage 14 |
| **Initial Capacity Target** | 2,000 enrolled students / institution | Validated against agreed concurrent-user, attendance, fee, import, and PDF SLAs |
| **Deployment Modes** | SaaS + Standalone Individual | Single tenant-aware codebase controlled via `TENANCY_MODE=saas\|standalone` |
| **Architecture** | Modular Monolith | Pure PSR-4 `app/Modules/{Domain}/` with per-module `ModuleServiceProvider` (no conflicting third-party modular package) |
| **Tenant Model** | Database-per-Institution | `stancl/tenancy` v3.x stable (`CentralControl DB` + per-institution `Tenant DB`; multiple campuses share one institution DB via `campus_id`) |
| **Backend** | Laravel 13 (PHP 8.3+) | Integrated auth, queues, notifications, REST APIs, and first-party Laravel AI SDK |
| **Back-Office UI** | FilamentPHP v5 + Livewire v4 + Tailwind CSS v4.1+ | Open-source multi-panel dashboards (Super Admin, School Admin, Principal, Accountant, Teacher) |
| **Parent & Student UI** | Custom Livewire v4 + Tailwind CSS v4.1+ + Alpine.js (PWA) | Mobile-first portals + resilient offline attendance queue |
| **Database** | MySQL 8.4 LTS | Long-term supported release (MySQL 8.0 EOL April 2026); strict `BIGINT` / `DECIMAL(12,2)` currency types |
| **API & Auth** | Laravel REST API + Sanctum + Spatie Permission | Unified authentication and granular RBAC |
| **Cache & Queues** | Redis + `Bus::batch` | Tenant-prefixed cache; chunked batch jobs (local Windows: `queue:work`; Linux VPS: Laravel Horizon) |
| **File Storage** | S3-Compatible Storage | Tenant-isolated paths (`tenants/{tenant_id}/...`) via `FilesystemTenancyBootstrapper` |
| **Quality Gates** | PestPHP + Larastan (Level 6+) + Laravel Pint | Automated static analysis, formatting, and mandatory cross-tenant isolation tests |
| **VCS & IDE** | Git + GitHub + Google Antigravity | Docs-first, plan-approved, auditable engineering workflow |

### Environment Matrix (Pinned via Composer Before Stage 4 Implementation)

| Component | Windows Local Development | Linux VPS Production |
| :--- | :--- | :--- |
| **PHP** | 8.3+ | 8.3+ (PHP-FPM + Nginx) |
| **Composer** | Latest compatible stable (exact versions pinned in `composer.json` / `composer.lock`) | Identical locked dependencies |
| **Node.js** | Supported LTS | Supported LTS (build step) |
| **Database** | MySQL 8.4 LTS | MySQL 8.4 LTS |
| **Redis** | WSL2 or Docker | Native Linux Redis Server |
| **Queue Worker** | `php artisan queue:work` | Supervisor + Laravel Horizon |
| **Core Packages** | Laravel 13 · Filament 5 · Livewire 4 · Tailwind 4.1+ · `stancl/tenancy` v3.x | Verified identical versions |

---

## 2. Complete Module Architecture & Boundaries (15 Functional Groups)

### Module Organization & Communication Rules
* **Directory Structure:** Pure PSR-4 `app/Modules/{ModuleName}/` (Models, Actions, Services, Events, Listeners, Policies, DTOs, Providers), each registered through a clean `ModuleServiceProvider`. Filament resources remain cleanly organized under `app/Filament/` and delegate all business logic to module Actions/Services.
* **Transactional Consistency vs. Side Effects:**
  * Use **explicit Service/Action interfaces** inside `DB::transaction()` for cross-module operations requiring immediate transactional consistency (e.g., admitting a student and generating initial fee ledger obligations).
  * Use **Laravel Events & Listeners** strictly for independent side effects, notifications, and asynchronous audit/analytics work.
  * **Hard Boundary:** No module may ever directly query or mutate another module's database tables.

### Master Module Hierarchy
1. **Platform Administration:** Organisation · Institution · Campus · Tenant Registry · Subscriptions · Feature Flags · Configuration
2. **Identity & Access Management:** Users · Roles · Permissions · 2FA · Maker-Checker Approvals · Tamper-Evident Audit Logs
3. **Admission & Student Management:** Enquiries · Applications · Verification · Scholar Register (SR) · Profiles · Guardians · Documents · Dynamic Certificates (TC/Bonafide/Character) · Configurable Session Rollover
4. **Staff & Faculty Management:** Teachers · Faculty · Employees · Departments · Qualifications · Allocations
5. **Academic Management:** Configurable Academic Sessions · Boards · Classes/Programmes · Sections/Batches · Subject/Course Enrollment (NEP/CBCS-ready) · Grading Rules
6. **Timetable & Attendance:** Timetables · Configurable Substitute Teacher Allocator · Daily/Period Attendance · Resilient Offline PWA Sync · Staff Attendance · Leave
7. **Fees & Finance:** Immutable Double-Entry Ledger · Payment Reconciliation & Exception Resolution Engine · Fee Structures · Sibling Multi-Child Checkout · UPI QR/Virtual Accounts · Maker-Checker Concessions/Reversals · Cash Counter Closing · Tally Export · Financial Period Lock
8. **Learning Management:** Homework · Assignments · Study Materials · Submissions · Teacher Review
9. **Examination & Results:** Configurable Board Grading Engine · Schedules · Marks Entry · Maker-Checker Corrections · Re-evaluation · Chunked Batch PDF Report Cards & Transcripts
10. **Communication & Calendar:** Holidays · Events · PTM · Circulars · Consent-Aware Multi-Channel Fallback (Push → WhatsApp → DLT SMS) · Credit Cap (Stage 12) & Commercial Wallet (Stage 16)
11. **Library Management:** Catalog · Inventory · Issue/Return · Fines
12. **Transport & Hostel:** Vehicles · Routes · Stops · Drivers · GPS Hooks · Hostel Rooms · Allocation
13. **HR, Payroll & Inventory:** Employees · Leave · Payroll · Payslips · Assets · Stock · Vendors
14. **College & University Management:** Faculties · Departments · Programmes · Credits · Semesters · Internal/External Exams · SGPA/CGPA · Backlogs · Internships · Placements
15. **Analytics, Compliance & AI Add-ons:** UDISE+/AISHE Readiness Check · APAAR/ABC/DigiLocker Readiness · DPDP Governance & Consent Ledger · Payment/SMS APIs · Optional AI Co-Pilot (Release 2+)

---

## 3. Complete Stage-Wise Roadmap (Stages 0–18)

### Stage 0 — Product Discovery, Naming Glossary & Performance SLAs
* Define product vision, target institutions, user personas, MVP vs. future boundaries, and deployment requirements.
* Lock `docs/00-glossary-and-conventions.md` (`AcademicSession`, `Campus`, `Guardian`, `AcademicUnit`, `Enrollment`, etc.) so database, UI, and API terminology stays consistent.
* **Lock Concrete Capacity & Performance SLAs** for the 2,000-student pilot (2,000 enrolled students ≠ 2,000 simultaneous users):
  * Expected concurrent active users (normal vs. result-day peak).
  * Peak attendance submissions per minute.
  * Concurrent fee checkout & webhook transactions.
  * 2,000-row Excel import processing time target.
  * 2,000-student batch PDF report card generation time target.
* **Deliverables:** `00-product-vision.md`, `00-glossary-and-conventions.md`, Project Scope, Feature Matrix, MVP Scope, Capacity & Performance Targets.

### Stage 1 — Complete Product Requirements (School PRD + Privacy & College Compatibility)
* Author complete School ERP functional and non-functional requirements across core workflows.
* **Mandatory Exception Workflows:** Mid-session admission (pro-rata fee), mid-session TC/dropout (dues clearance & refund), payment failure/timeout/cheque bounce, receipt reversal/credit note, marks grace/re-evaluation, and configurable session rollover.
* **Privacy & Data Minimization Requirements:** Define mandatory vs. optional student fields; mark `social_category`, `bpl_status`, and `blood_group` as **optional, purpose-based, and access-restricted** fields.
* **College Scope at Stage 1:** Lock College Schema Compatibility Rules in `docs/03-college-prd.md`; defer full College ERP workflows to Stage 14.
* **Deliverables:** `01-master-prd.md`, `02-school-prd.md`, `03-college-prd.md` (compatibility rules), `04-module-hierarchy.md`, `05-role-permission-matrix.md`, `AGENTS.md`.

### Stage 2 — System Architecture, Database & Security Design *(Critical Gate)*
* **Tenancy Architecture:**
  * **Central Control Database:** Tenant registry, domains, subscriptions, feature flags, deployment metadata.
  * **Tenant Database:** Each institution's isolated operational data. Multiple campuses under one institution share that institution's Tenant DB scoped by `campus_id`.
  * **Standalone Installation:** Uses the exact same tenant-aware application architecture pointing to a dedicated institutional database (`TENANCY_MODE=standalone`).
  * **Strict Connections:** Central models use `CentralConnection`; Tenant models use `TenantConnection`. Never mix single-DB `BelongsToTenant` patterns.
* **Schema & Security Locks:**
  * Day-1 `subject_enrollments` abstraction supporting Class 11–12 streams and future NEP/CBCS College electives.
  * Double-entry append-only ledger schema using `BIGINT` (paisa) or `DECIMAL(12,2)`.
  * Zero raw Aadhaar storage; Laravel `encrypted` casting for sensitive PII (Bank Account, PAN, Salary, APAAR ID) paired with **HMAC-SHA256 blind indexes** wherever searchable/unique lookup is required.
  * Optional, purpose-based, access-restricted sensitive demographic fields + `parental_consents` ledger table.
* **Deliverables:** `06-system-architecture.md`, `07-database-erd.md`, `08-tenant-architecture.md`, `09-security-architecture.md`, `10-api-documentation.md`, initial `docs/adr/` records.

### Stage 3 — UI/UX & Design System
* Verify **FilamentPHP v5 + Livewire v4 + Tailwind v4.1+** compatibility and multi-panel architecture (Super Admin, School Admin, Principal, Accountant, Teacher, and future College panels).
* Design lightweight custom **Livewire v4 + Tailwind + Alpine.js PWA** for Parent Portal, Student Portal, and Teacher Mobile Attendance.
* Standards: Responsive desktop/mobile, global search, reusable data tables, filters, charts, English/Hindi localization, light/dark themes.
* **Deliverables:** `11-ui-ux-guidelines.md`, screen inventory, component standards, navigation flows.

### Stage 4 — Project Foundation & Development Environment
1. GitHub repo, branch protection, and GitHub Actions CI pipeline.
2. Documented **Windows local setup** (PHP 8.3+, Composer pinned versions, Node LTS, MySQL 8.4 LTS, Redis via WSL2/Docker) and **Linux VPS production setup**.
3. Laravel 13, Filament 5, Livewire 4, Tailwind 4.1+, `stancl/tenancy` v3.x (`TENANCY_MODE=saas|standalone`), Redis cache/queue isolation, S3 path isolation.
4. **Resumable Tenant-wise Migration Runner with Failure Isolation & Explicit Down-Migrations:** Executes tenant migrations one institution at a time with checkpointing, per-tenant failure isolation/logging, resume-from-failure capability, and explicit tested `down()` migrations (respecting MySQL DDL implicit commits rather than assuming transactional DDL rollback).
5. Quality gates active: PestPHP, Larastan (Level 6+), Laravel Pint, `/health` API endpoint, PII-scrubbed application logging, and `TenantDemoSeeder` framework.
* **Deliverable:** Verified, CI-passing application foundation.

### Stage 5 — Core Platform, Security & Tamper-Evident Audit Governance
* Organisation, Institution, Campus provisioning, tenant identification/DB switching, standalone mode, module feature flags, branding.
* Authentication, 2FA, session management, RBAC (`spatie/laravel-permission`), and reusable **Maker-Checker Approval Engine**.
* **Tamper-Evident Audit Logging:** Append-only audit logs with SHA-256 hash-chaining (`previous_hash` + `row_hash`), restricted DB/admin privileges, protected external append-only log backups (S3/R2), and mandatory logging of sensitive-field "View Full" reveals.
* **Mandatory Security Gate:** Automated PestPHP cross-tenant isolation test suite.
* **Deliverable:** Hardened, audit-ready core platform.

### Stage 6 — School & Configurable Academic Configuration
* School profile, Board configuration (CBSE, ICSE, State Boards), **Configurable Academic Sessions** (supports April–March, June–May, or institution-specific start/end dates), Terms/Semesters.
* Classes, Sections, Subjects, Subject Groups, Class Teachers, Academic Calendar, Promotion Rules, and Academic/Financial Period Locking controls.
* **Deliverable:** Flexible school academic configuration engine.

### Stage 7 — Student, Parent, Staff & Lifecycle Management
* Admission enquiry → online application → verification → registration → Admission No. & Scholar Register (SR) No. → Guardian linking → secure document vault.
* **State Machines (`spatie/laravel-model-states`):** Strict lifecycle validation (`Enquiry → Applied → Verified → Admitted → Active → Promoted / Transferred / Alumni`).
* **Secure Dry-Run Excel Importer:** Validates file type/size, sanitizes spreadsheet formulas (CSV/Excel injection prevention), dry-runs 2,000+ rows before commit, and reports exact row-level errors.
* **Dynamic Certificate Engine:** Placeholder-driven templates (`{{student_name}}`, `{{dob_in_words}}`, `{{apaar_id}}`, `{{sr_number}}`) for TC, Bonafide, and Character Certificates.
* **Configurable Academic Session Rollover Wizard:** Guided transition for bulk promotion, detained students, Alumni archival, and unpaid arrear carry-forward on any configured session schedule.
* Staff profiles, employment info, qualifications, accounts, and class/subject allocation.
* **Deliverable:** Complete student, guardian, and staff lifecycle management.

### Stage 8 — Timetable, Configurable Substitution & Resilient Offline Attendance
* Class/teacher timetables with clash detection.
* **Configurable Substitute Teacher Allocator:** Configurable school shift/cutoff times and substitution rules; identifies available free teachers per period on staff leave with 1-click assignment and alert.
* Daily, period-wise, and bulk student attendance + Maker-Checker correction approval; staff attendance, leave applications, attendance reports, and parent absentee alerts.
* **Resilient Offline-First Attendance PWA:**
  * Minimal offline payload cached in IndexedDB (`student_id`, `roll_no`, `name` only — no parent phone/address PII).
  * UUID `client_sync_id` for strict duplicate-sync prevention.
  * Automatic retry with exponential backoff on reconnection.
  * **Server-Wins Conflict Resolution:** If admin/web already finalized attendance for that slot, late offline edits are rejected cleanly and surfaced in a **Failed Sync Dashboard/Drawer** for review.
  * **Session Expiry Guard (401/419):** Preserves unsynced IndexedDB records across re-authentication so offline attendance is never lost.
* **Deliverable:** Reliable attendance and daily operations module.

### Stage 9 — Payment Reconciliation & Exception Resolution Engine (Fees & Finance)
* **Double-Entry Immutable Ledger:** Append-only Debit/Credit entries (`BIGINT` paisa / `DECIMAL(12,2)`) for Invoices, Payments, Discounts, Scholarships, Late Fees, Refunds, and Cheque Bounces. Paid receipts are never edited or deleted; corrections occur strictly via Maker-Checker approved Reversals / Credit Notes.
* **Reconciliation & Exception Controls:**
  1. Payment webhook idempotency keys & signature verification.
  2. Failed, abandoned, and pending payment state handling.
  3. Duplicate payment prevention and over-payment detection.
  4. Automatic scheduled reconciliation (gateway status polling) + manual reconciliation tools.
  5. Reversal and credit-note Maker-Checker approval workflow.
  6. Financial Period Locking on closed academic sessions.
  7. Dedicated **Reconciliation Exception Reports** to surface, track, and resolve mismatches.
* **Indian School Workflows:** Class-wise structures, installments, mid-session pro-rata fees, sibling discounts, partial payments, **Single-Checkout Multi-Child Sibling Payment**, Student-Specific UPI QR / Virtual Accounts (sandbox-first), Daily Cash/UPI/Cheque Counter Closing Report, and **1-Click Tally Prime XML/Excel Export**.
* **Deliverable:** Audit-ready, traceable school finance engine.

### Stage 10 — Homework & Learning Management
* Homework creation, class/subject allocation, due dates, tenant-isolated signed-URL S3 file attachments (with MIME/size validation), student submissions, teacher review, study materials, and completion reports.
* **Deliverable:** Secure learning management foundation.

### Stage 11 — Configurable Examinations & Batch Results
* Formula-driven configurable board grading engine (CBSE, ICSE, State Boards — zero hardcoded grading).
* Exam schedules, max/pass marks, marks entry, verification, Maker-Checker post-lock modifications, grace marks, and re-evaluation workflows.
* **Chunked Batch Processing (`Bus::batch`):** Generates 2,000+ PDF report cards/mark sheets asynchronously with progress tracking and retry handling.
* **Deliverable:** Complete board-flexible examination system.

### Stage 12 — Consent-Aware Communication & User Portals (PWA)
* School calendar (holidays, events, PTM, exam schedules), notices, and circulars.
* **Consent-Aware Multi-Channel Fallback:**
  1. Web/App Push Notification (Primary, zero variable cost)
  2. Official WhatsApp Business Cloud API
  3. TRAI DLT-Compliant SMS
  * *Smart Routing Rule:* Fallback strictly respects **recipient consent, real delivery status, approved templates, and provider availability** — never blindly broadcasts across all channels.
* **MVP Cost Guard (Stage 12):** Basic per-institution **Message Credit Counter & Hard Sending Cap** (platform admin allocates trial/manual credits; sending halts automatically at zero). Full self-serve wallet & commercial billing moves to Stage 16.
* Mobile-friendly Parent, Teacher, and Student PWA portals.
* **Deliverable:** Release 1 School ERP MVP ready for controlled testing.

### Stage 13 — Advanced School ERP & Optional AI Co-Pilot
* Optional demand-driven operational modules: Library, Transport (routes/vehicles/GPS hooks), Hostel, HR & Payroll, Inventory, Canteen, Alumni, Institutional Analytics.
* Optional AI Co-Pilot (Laravel 13 AI SDK): Bilingual English/Hindi Circular Drafter, Smart Timetable Clash Resolver, Principal Natural-Language Reports (over verified read-only templates), and Student Early-Warning Radar.
* **Deliverable:** Advanced School ERP release.

### Stage 14 — College & University ERP
* Author complete `docs/03-college-prd.md` building on Day-1 `subject_enrollments` and academic abstractions.
* Faculties, Departments, Programmes, Courses, Semesters, Credits, configurable NEP 2020 / CBCS electives, Semester Registration.
* Internal/External/Practical exams, Grade Points, SGPA/CGPA, Backlogs, Re-evaluation, Official Transcripts, Internships, Placements, Alumni.
* **Deliverable:** Production College & University ERP release.

### Stage 15 — Indian Education Integrations & DPDP Compliance Governance
* **Ecosystem Readiness (Subject to Official API Access):** UDISE+, APAAR, ABC, AISHE, DigiLocker, Production Payment Gateways, TRAI DLT SMS & WhatsApp APIs.
* **Compliance Health Check Dashboard:** Pre-validates records before UDISE+/AISHE export or submission.
* **DPDP Act 2023 & DPDP Rules 2025 Readiness:**
  * Rules notified **13 November 2025**; **Consent Manager** provisions commenced **13 November 2026** (architecturally distinct from ordinary institutional/parental consent records); core **Data Fiduciary** obligations (Section 9 verifiable parental consent, notices, security safeguards, breach notification, data principal rights) take full legal effect **13 May 2027**.
  * **Explicit Legal Role Separation:** Educational Institution = **Data Fiduciary**; ERP Platform Provider = **Data Processor** (governed by Data Processing Agreements).
  * **Mandatory Governance Workflows:** Data Principal Rights (access, correction, erasure, grievance redressal), Data Retention & Automated Deletion policies, Verifiable Parental Consent Ledger, Breach Response & Notification SOPs, and formal **legal review before production launch**.
* **Deliverable:** India-ready compliance and integration layer.

### Stage 16 — SaaS Commercialization, Messaging Wallet & Standalone Packaging
* **SaaS Model:** Tenant onboarding, subscription plans (monthly/yearly/per-student), free trials, module packages, usage limits, tenant branding, custom domains, automated renewal/suspension/reactivation, and **Auto-Resetting Demo Sandbox Tenant**.
* **Complete Commercial Messaging Wallet & Billing:** Self-serve credit top-ups (payment gateway), GST invoicing, consumption ledger, low-balance alerts, and channel rate cards.
* **Standalone Model:** Dedicated hosting via `TENANCY_MODE=standalone`, custom branding/config/feature flags, independent backups, update & migration tooling — zero per-client code forks.
* **Deliverable:** Commercial deployment & billing platform.

### Stage 17 — Complete Testing, Security Audit & Concurrency/Load Verification
* Continuous PestPHP (Unit, Feature, Integration, API), Larastan (Level 6+), browser E2E, and security testing culminating in release hardening.
* **Mandatory Security & Red-Team Scenarios:** Duplicate fee payment & webhook replay, payment timeout reconciliation, unauthorized marks edit, cross-tenant DB/cache/queue/S3 leakage, PII leakage check in logs, Excel formula injection, failed tenant migration recovery, and live **backup restoration drills**.
* **Concurrency & Load Verification:** Validate all Stage 0 SLAs (concurrent users, peak attendance, concurrent fee checkouts, 2,000-row Excel import, 2,000-PDF batch generation).
* **Deliverable:** Approved Production Release Candidate.

### Stage 18 — Linux VPS Production Deployment, Recovery Drills & Pilot Launch
* Linux VPS setup (Nginx, PHP 8.3+, MySQL 8.4 LTS, Redis, Supervisor, Laravel Horizon, Scheduler, SSL, firewall, automated off-site backups, monitoring, PII-safe error tracking).
* Pre-launch **Backup & Disaster Recovery Drill**, pilot data import via Secure Excel Importer, Admin/Accountant/Teacher training, Parent onboarding, live pilot launch, and structured post-launch iterations.
* **Deliverable:** Live production ERP operating on a real pilot institution.

---

## 4. Final Release Strategy

| Release | Name | Stages | Outcome |
| :--- | :--- | :--- | :--- |
| **Release 0** | Product & Platform Foundation | Stages 0–5 | Locked PRD, Architecture, Schema, Design System, Audit-Ready Core |
| **Release 1** | School ERP MVP | Stages 6–12 | Commercial K–12 ERP: Academics, Admissions, Offline Attendance, Reconciliation-Ready Fees, LMS, Exams, Portals |
| **Release 2** | Advanced School ERP | Stage 13 | Library, Transport, Hostel, HR/Payroll, Inventory, Analytics, Optional AI Co-Pilot |
| **Release 3** | College & University ERP | Stage 14 | Higher Education & NEP/CBCS ERP on the same unified codebase |
| **Release 4** | Commercial & India Compliance Scale | Stages 15–18 | Govt Integrations, DPDP 2027 Governance, SaaS + Messaging Billing, Audit & Pilot Launch |

---

## 5. Google Antigravity Methodology & Repository Structure

### 7-Step Controlled Execution Loop
1. **Planning** → Author spec, DB impact, and structured Antigravity task prompt.
2. **Antigravity Analysis** → Inspect existing files/ADRs and produce implementation plan.
3. **Human Approval Gate** → Review and approve plan, schema, and file scope.
4. **Scoped Implementation** → Edit strictly within approved module/files.
5. **Automated Verification** → Run PestPHP (including tenant isolation), Larastan (L6+), Pint, and browser checks.
6. **Review** → Inspect diffs, migrations, logs (verify zero PII), and test output.
7. **Git Commit & Docs Update** → Commit approved milestone and update docs/ADRs.

### Repository Structure
```text
INDIAN-EDUCATION-ERP/
├── AGENTS.md
├── README.md
├── docs/
│   ├── adr/
│   │   ├── 001-modular-monolith-and-filament.md
│   │   ├── 002-db-per-tenant-and-standalone-mode.md
│   │   ├── 003-double-entry-ledger-and-reconciliation.md
│   │   └── 004-dpdp-privacy-and-zero-aadhaar-storage.md
│   ├── 00-product-vision.md
│   ├── 00-glossary-and-conventions.md
│   ├── 01-master-prd.md
│   ├── 02-school-prd.md
│   ├── 03-college-prd.md
│   ├── 04-module-hierarchy.md
│   ├── 05-role-permission-matrix.md
│   ├── 06-system-architecture.md
│   ├── 07-database-erd.md
│   ├── 08-tenant-architecture.md
│   ├── 09-security-architecture.md
│   ├── 10-api-documentation.md
│   ├── 11-ui-ux-guidelines.md
│   ├── 12-testing-strategy.md
│   ├── 13-deployment-guide.md
│   ├── 14-development-roadmap-v1.1.md   # Historical baseline (read-only)
│   └── 14-development-roadmap-v1.2.md   # Active locked baseline
├── app/
│   ├── Modules/                         # Pure PSR-4 domain modules
│   ├── Filament/                        # Multi-panel back-office UI
│   └── ...
├── database/
│   ├── migrations/
│   │   └── tenant/                      # Per-institution tenant migrations
│   └── seeders/                         # Includes realistic Indian TenantDemoSeeder
├── resources/                           # Custom Livewire v4 + Tailwind + Alpine PWA
└── tests/
    └── Feature/Tenancy/                 # Mandatory cross-tenant isolation suite
```

---

## 6. Master Progress Tracker (0 / 19)

* [ ] **Stage 0** — Product Discovery, Naming Glossary & Concurrency SLAs
* [ ] **Stage 1** — School PRD, Exception Workflows, Privacy Rules & College Compatibility
* [ ] **Stage 2** — System Architecture, ERD, Ledger & Tenant Isolation Design
* [ ] **Stage 3** — UI/UX Design System (Filament v5 + PWA Verification)
* [ ] **Stage 4** — Project Foundation, Windows/Linux Setup, CI & Resumable Migration Runner
* [ ] **Stage 5** — Core Platform, Tenancy, RBAC, Maker-Checker & Tamper-Evident Audit Logs
* [ ] **Stage 6** — School & Configurable Academic Configuration
* [ ] **Stage 7** — Student, Parent, Staff, Secure Importer, Certificates & Session Rollover
* [ ] **Stage 8** — Timetable, Configurable Substitute Allocator & Resilient Offline Attendance
* [ ] **Stage 9** — Double-Entry Fees, Reconciliation & Exception Resolution Engine
* [ ] **Stage 10** — Homework & Secure Tenant-Isolated LMS
* [ ] **Stage 11** — Configurable Examinations & Chunked Batch PDF Engine
* [ ] **Stage 12** — Consent-Aware Communication (with Credit Cap) & User Portals (PWA)
* [ ] **Stage 13** — Advanced School ERP & Optional AI Co-Pilot
* [ ] **Stage 14** — College & University ERP (NEP/CBCS)
* [ ] **Stage 15** — India Integrations (UDISE+/APAAR/ABC/AISHE) & DPDP 2027 Compliance
* [ ] **Stage 16** — SaaS Billing, Commercial Messaging Wallet & Standalone Packaging
* [ ] **Stage 17** — Complete Testing, Security Audit & Concurrency/Load Verification
* [ ] **Stage 18** — Linux VPS Production Deployment, Recovery Drills & Pilot Launch

---

## 7. Immediate Next Milestone: Stage 0 + Stage 1 (Docs-Only)

**Strict Rule:** Zero application code, zero migrations, and zero deployment until Stage 0 + Stage 1 documents are reviewed and approved.

1. Initialize repository with `AGENTS.md`, `docs/14-development-roadmap-v1.1.md` (baseline), and `docs/14-development-roadmap-v1.2.md` (active).
2. Generate Stage 0 + Stage 1 deliverables: `00-product-vision.md`, `00-glossary-and-conventions.md`, `01-master-prd.md`, `02-school-prd.md`, `03-college-prd.md` (compatibility rules), `04-module-hierarchy.md`, and `05-role-permission-matrix.md`.
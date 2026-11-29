# Indian Education ERP — Product Vision & Capacity SLAs

**Document Stage:** Stage 0 (Product Discovery & Capacity Planning)  
**Roadmap Reference:** [`docs/14-development-roadmap-v1.2.md`](14-development-roadmap-v1.2.md)  
**Status:** Draft for Stage 0/1 Review

---

## 1. Product Vision

**Indian Education ERP** is a commercial-grade, audit-ready, tamper-evident, and privacy-first institutional management platform purpose-built for the Indian education ecosystem. It empowers K–12 schools (Release 1 MVP) and higher-education institutions (Release 3) to run admissions, academics, resilient offline attendance, double-entry fee accounting, board-flexible examinations, and consent-aware parent communication from **one unified, modular codebase** deployable either as multi-tenant SaaS or as a dedicated standalone installation.

### Core Product Pillars
1. **Audit-Grade Financial & Academic Integrity:** Immutable double-entry fee ledger (`BIGINT` paisa), Maker-Checker dual-control approvals, financial/academic period locks, automated payment gateway reconciliation, and SHA-256 hash-chained tamper-evident audit logs.
2. **Built for Indian Institutional Reality:** Configurable academic sessions (April–March, June–May, custom dates), CBSE/ICSE/State Board grading engines, Scholar Register (SR) numbering, TC/Bonafide/Character certificates, sibling multi-child fee checkout, UPI QR/Virtual Accounts, Tally Prime export, TRAI DLT SMS & WhatsApp fallback, and resilient offline-first teacher attendance PWA.
3. **Privacy-by-Design (DPDP Act 2023 / Rules 2025):** Zero raw 12-digit Aadhaar storage (APAAR ID + UDISE PEN instead), encrypted + blind-indexed PII, optional purpose-based access-restricted demographics, zero PII in application logs, and explicit Data Fiduciary (Institution) vs. Data Processor (ERP Provider) boundaries.
4. **Unified Multi-Mode Architecture:** Single tenant-aware Laravel 13 modular monolith supporting both multi-tenant SaaS (`TENANCY_MODE=saas`) and dedicated single-institution deployments (`TENANCY_MODE=standalone`) with Day-1 schema compatibility for College & University workflows (NEP 2020 / CBCS).

---

## 2. Target Institutions & Market Segments

| Segment | Release Target | Characteristics | Deployment Mode |
| :--- | :--- | :--- | :--- |
| **Independent K–12 Schools** | Release 1 (MVP) | Nursery–Class 12; 300–2,500 students; CBSE, ICSE, or State Boards; single campus | SaaS or Standalone |
| **Multi-Campus School Trusts / Societies** | Release 1 (MVP) | One `Organisation` overseeing multiple `Institution`s and/or multi-campus schools sharing an institutional Tenant DB scoped by `campus_id` | SaaS (or Dedicated Trust Cluster) |
| **Coaching / Junior Colleges (11–12)** | Release 1 (MVP) | Stream & elective selection via Day-1 `subject_enrollments`, custom sessions, competitive/board exam grading | SaaS or Standalone |
| **Colleges & Universities** | Release 3 (Stage 14) | Faculties, departments, NEP 2020 / CBCS credit-based programmes, semesters, SGPA/CGPA, backlogs, placements | SaaS or Standalone |

---

## 3. Target User Personas

All personas map 1-to-1 to canonical RBAC roles defined in [`docs/05-role-permission-matrix.md`](05-role-permission-matrix.md).

1. **Super Admin (`super_admin`):** Central SaaS platform operator managing tenant provisioning, subscriptions, feature flags, message credit allocations, and platform health without unlogged access to tenant student/financial PII.
2. **Organisation Admin (`organisation_admin`):** Trust/society director managing consolidated governance and cross-campus/cross-institution oversight across all campuses belonging to an `Organisation`.
3. **School Admin (`school_admin`):** Back-office institutional administrator managing campus settings, academic session setup, student admissions/imports, staff records, certificates, and daily operational workflows.
4. **Principal (`principal`):** Institutional head and primary **Checker** in Maker-Checker workflows—approving fee concessions, receipt reversals, TC dues waivers, post-lock marks edits, and academic/financial period unlocks.
5. **Vice Principal / Academic Coordinator (`academic_coordinator`):** Academic operations lead overseeing timetables, substitute teacher allocation, exam schedules, marks verification, and secondary academic approvals.
6. **Accountant (`accountant`):** Finance operator managing fee structures, counter collections (Cash/UPI/Cheque), reconciliation exceptions, daily counter closing reports, Tally Prime exports, and initiating fee concessions/reversals (Maker).
7. **Class Teacher (`class_teacher`):** Primary classroom mentor taking daily attendance (including offline PWA), reviewing student profiles for their assigned section, entering report card remarks, and coordinating PTM notices.
8. **Subject Teacher (`subject_teacher`):** Instructional staff taking period-wise attendance, publishing homework/study materials, grading submissions, and entering subject marks.
9. **Parent / Guardian (`guardian`):** Family stakeholder accessing the mobile-first PWA to view multi-child attendance, homework, exam report cards, circulars, consent preferences, and single-checkout sibling fee payments.
10. **Student (`student`):** Learner accessing the Student PWA to view timetables, attendance summaries, homework, digital study materials, exam schedules, and published report cards.

---

## 4. MVP (Release 1) vs. Future Release Boundaries

| Capability Area | Release 0 (Stages 0–5) | Release 1: School ERP MVP (Stages 6–12) | Release 2: Advanced School (Stage 13) | Release 3: College & Univ (Stage 14) | Release 4: Scale & Compliance (Stages 15–18) |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Specs, Architecture & Core Foundation** | PRDs, Glossary, Architecture, ERD, UI/UX, CI, Resumable Tenant Migrations, RBAC, Maker-Checker, SHA-256 Audit Logs | Active on Tenant DB | Active | Active | Hardened & Load-Tested |
| **School Academics & Lifecycle** | — | Configurable Sessions, Boards, Classes/Sections, `subject_enrollments`, Admissions, SR No., 2,000-row Excel Importer, Dynamic Certificates, Rollover Wizard | — | Extended to Semesters, Credits, NEP/CBCS Electives | UDISE+/AISHE/APAAR Readiness Checks |
| **Timetable & Attendance** | — | Timetable + Clash Detection, Configurable Substitute Allocator, Daily/Period Attendance, Resilient Offline PWA | Biometric/RFID Hooks (optional) | Lecture/Lab Credit Attendance | Scale Hardened |
| **Fees & Finance** | — | Immutable `BIGINT` (`*_paisa`) Double-Entry Ledger, Structures, Multi-Child Sibling Checkout, Sandbox UPI QR/VA, Reconciliation Engine, Counter Closing, Tally Export | — | Semester/Hostel/Exam Fee Extensions | Production Gateway Onboarding & GST SaaS Billing |
| **LMS & Examinations** | — | Homework, Signed S3 Attachments, Submissions, Configurable Board Grading Engine, Marks Lock & Grace/Re-eval, `Bus::batch` PDF Report Cards | — | Internal/External/Practical Marks, SGPA/CGPA, Backlogs, Transcripts | — |
| **Comms & User Portals** | — | Consent-Aware Fallback (`Push → WhatsApp → DLT SMS`), **MVP Credit Counter & Hard Cap**, Parent/Teacher/Student PWA | Optional Bilingual AI Co-Pilot | College Portals | **Commercial Self-Serve Messaging Wallet & GST Invoicing** |
| **Extended Operations** | — | — | Library, Transport/GPS Hooks, Hostel, HR & Payroll, Inventory, Canteen, Alumni | Internships & Placements | DPDP 2027 Governance, SaaS Auto-Reset Demo, Pilot VPS Launch |

---

## 5. Deployment Overview (`TENANCY_MODE=saas|standalone`)

Both deployment modes execute the **exact same codebase** without per-client forks:

- **Database Isolation (`stancl/tenancy` v3.x):**
  - **Central Control DB (`CentralConnection`):** Stores `Tenant` registry, domains/subdomains, subscription plans, feature flags, deployment mode metadata, and platform audit records.
  - **Tenant DB (`TenantConnection`):** Isolated MySQL 8.4 LTS database per `Institution`. Multi-campus institutions share their dedicated Tenant DB scoped strictly via `campus_id`.
- **SaaS Mode (`TENANCY_MODE=saas`):** Subdomain/custom-domain tenant identification routes each request, Redis cache prefix, `Bus::batch` queue payload, and S3 storage path (`tenants/{tenant_id}/...`) to the resolved institution.
- **Standalone Mode (`TENANCY_MODE=standalone`):** Single-institution VPS or on-premise deployment resolves directly to the dedicated institutional Tenant DB using the identical `TenantConnection`, RBAC, Maker-Checker, and migration runner pipelines.
- **Environment Parity:** Windows local development (`php artisan queue:work` + MySQL 8.4 + Redis via WSL2/Docker) mirrors Linux VPS production (Nginx + PHP 8.3+ FPM + MySQL 8.4 LTS + Redis + Supervisor + Laravel Horizon).

---

## 6. Capacity & Performance SLAs (2,000-Student Pilot Baseline)

An institution with **2,000 enrolled students** does not generate 2,000 simultaneous requests per second; traffic exhibits predictable morning attendance spikes, fee-deadline waves, and result-publication peaks.

### Baseline Pilot Hardware Profile
All Release 1 SLAs below are calibrated for a single baseline production VPS:
- **Compute & Memory:** **2 vCPU / 8 GB RAM** Linux VPS (Nginx, PHP 8.3+ FPM, MySQL 8.4 LTS, Redis, Supervisor + Laravel Horizon)
- **Object Storage:** S3-compatible bucket for pre-generated PDFs, homework attachments, and document vaults (served via time-limited signed URLs so heavy binary downloads bypass PHP-FPM)

### Locked Performance & Throughput SLAs

| Metric / Workload | Target SLA | Measurement Conditions & Architectural Controls |
| :--- | :--- | :--- |
| **Normal Day Concurrent Users** | **150 concurrent active user sessions** | Typical school hours (staff back-office, attendance, homework checks, routine fee lookups). **p95 response ≤ 300 ms**, **p99 ≤ 600 ms**, 0% 5xx errors. |
| **Result-Day / Circular-Blast Peak Concurrency** | **800 concurrent active user sessions** (5-minute active window; **~50–80 req/sec peak**) | Baseline **2 vCPU / 8 GB RAM** VPS hardware during report-card publication or urgent circular blasts. Report card PDFs are **pre-generated and delivered via signed S3 URLs** rather than rendered on-the-fly. **p95 page/API response ≤ 800 ms**, zero 5xx errors. |
| **Peak Attendance Submissions** | **150 submissions / minute** | Morning bell window (08:00–09:00 IST) across ~60–80 classes/sections plus buffered offline PWA sync bursts. **p95 write ≤ 400 ms**, zero lost syncs, idempotent `client_sync_id` deduplication. |
| **Concurrent Fee Checkouts & Webhooks** | **50 concurrent checkouts / minute** + **100 webhook callbacks / minute** | Fee due-date cutoff window. Webhook endpoint verifies signature, enforces idempotency key, acknowledges in **< 500 ms**, and posts double-entry ledger updates transactionally without race conditions. |
| **2,000-Row Excel Import Processing** | **≤ 15 seconds** (Dry-Run Validation) + **≤ 60 seconds** (Transactional Commit) | Dry-run validates MIME/size, sanitizes formula-injection prefixes (`=`, `+`, `-`, `@`, `\t`, `\r`), validates all 2,000 rows, and produces a downloadable row-error report before user confirmation. Approved commit executes in chunked `Bus::batch` jobs with live progress. |
| **2,000-Student Batch PDF Report Card Generation** | **≤ 15 minutes** end-to-end | Baseline **2 vCPU / 8 GB RAM** pilot VPS hardware. Executed asynchronously via chunked `Bus::batch` jobs (e.g., chunks of 50 students) with live progress tracking, per-chunk retry isolation, and high-fidelity bilingual English/Hindi font & template rendering uploaded directly to `tenants/{tenant_id}/report-cards/`. |
| **Backup & Recovery Objectives** | **RPO ≤ 24 hours** (daily automated off-site backup; optional binlog PITR) / **RTO ≤ 2 hours** | Verified via mandatory Stage 17/18 backup restoration drills before pilot go-live. |

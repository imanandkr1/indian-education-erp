# INDIAN EDUCATION ERP
**Master Development Roadmap — Version 1.1 (Historical Baseline — Superseded by v1.2)**

**Product Vision:** Build a commercial-grade, audit-proof, secure, and scalable ERP platform for Indian educational institutions — from K–12 schools to colleges and universities — deployable as both a multi-tenant SaaS platform and a standalone single-institution installation from one unified codebase.

**Development Environment:** Google Antigravity · **Architecture:** Event-Driven Modular Monolith · **Initial Pilot Target:** 2,000 enrolled students per institution.

---

## 1. Product & Technical Decisions (v1.1 Baseline)

| Item | Decision | Rationale |
| :--- | :--- | :--- |
| **Product** | Indian Education ERP | Unified institutional operating system |
| **Initial Release** | School ERP (MVP) | Fastest path to real pilot adoption and revenue |
| **Future Release** | College & University ERP | Enabled via schema compatibility locked in Stage 2 |
| **Initial Capacity Target** | 2,000 students / school | Verified via peak-usage load testing |
| **Deployment Modes** | SaaS + Standalone Individual | Single codebase controlled via `TENANCY_MODE=saas\|standalone` |
| **Architecture** | Event-Driven Modular Monolith | Domain isolation in `app/Modules/` (PSR-4 / `internachi/modular`); cross-module communication via Laravel Events |
| **Tenant Model** | Database-per-Institution | `stancl/tenancy` v3.x stable (`v3.10.1` supports Laravel 10–13) |
| **Backend** | Laravel 13 (PHP 8.3–8.5) | Stable release supported through March 2028, with native JSON resources and first-party Laravel AI SDK |
| **Back-Office UI** | FilamentPHP v5 + Livewire v4 + Tailwind CSS | 100% open-source multi-panel dashboards (Super Admin, School Admin, Principal, Accountant, Teacher) |
| **Parent & Student UI** | Custom Livewire v4 + Tailwind CSS + Alpine.js (PWA) | Lightweight mobile-app feel with offline attendance queue support |
| **Database** | MySQL 8.x | Proven relational integrity with strict `DECIMAL(12,2)` / `BIGINT` money handling |
| **API & Auth** | Laravel REST API + Sanctum + Spatie Permission | Unified token/cookie auth and granular RBAC |
| **Cache & Queues** | Redis + `Bus::batch` (Windows local: `queue:work`; Linux VPS: Laravel Horizon) | Full OS compatibility locally; visual queue monitoring and chunked PDF/invoice batching in production |
| **File Storage** | S3-Compatible Object Storage | Tenant-prefixed paths (`tenants/{tenant_id}/...`) via `FilesystemTenancyBootstrapper` |
| **Code Quality Gates** | PestPHP + Larastan (Level 6+) + Laravel Pint | Automated static analysis, formatting, and mandatory cross-tenant isolation tests |
| **Development IDE & VCS** | Google Antigravity + Git + GitHub | Docs-first, plan-approved, auditable engineering workflow |

---

## 2. Complete Module Architecture (15 Functional Groups)

1. **Platform Administration:** Organisation · Institution · Campus · Tenant Provisioning · Subscriptions · Feature Flags · Configuration
2. **Identity & Access Management:** Users · Roles · Permissions · 2FA · Maker-Checker Approvals · Immutable Audit Logs
3. **Admission & Student Management:** Enquiries · Online Applications · Verification · Scholar Register (SR) · Profiles · Parents · Documents · Dynamic Certificates (TC/Bonafide/Character) · Rollover & Promotion
4. **Staff & Faculty Management:** Teachers · Faculty · Employees · Departments · Qualifications · Class/Subject Assignments
5. **Academic Management:** Academic Sessions · Boards · Classes/Programmes · Sections/Batches · Subject/Course Enrollment (NEP/CBCS-ready) · Grading Rules
6. **Timetable & Attendance:** Class/Teacher Timetables · 7:30 AM Substitute Allocator · Daily/Period Attendance · Offline PWA Queue · Staff Attendance · Leave
7. **Fees & Finance:** Immutable Double-Entry Ledger · Fee Structures · Sibling Multi-Child Checkout · UPI QR/Virtual Accounts · Concessions (Maker-Checker) · Cash Counter Closing · Tally Export · Financial Period Lock
8. **Learning Management:** Homework · Assignments · Study Materials · Student Submissions · Teacher Review
9. **Examination & Results:** Exam Configuration · Schedules · Marks Entry · Marks Approval & Re-evaluation · Configurable Board Grading Engine · Batch PDF Report Cards & Transcripts
10. **Communication & Calendar:** Holidays · Events · PTM · Circulars · Multi-Channel Fallback (Push → WhatsApp Cloud API → TRAI DLT SMS) · Prepaid Message Credit Wallet
11. **Library Management:** Catalog · Inventory · Issue/Return · Barcode/QR · Fines
12. **Transport & Hostel:** Vehicles · Routes · Stops · Drivers · GPS Hooks · Hostel Rooms · Allocation
13. **HR, Payroll & Inventory:** Employee Records · Leave Policies · Salary Structures · Payslips · Assets · Stock · Vendors
14. **College & University Management:** Faculties · Departments · Programmes · Credit Structure · Semesters · Internal/External Exams · SGPA/CGPA · Backlogs · Internships · Placements
15. **Analytics, Compliance & AI Add-ons:** UDISE+/AISHE Readiness Dashboard · APAAR/ABC/DigiLocker Readiness · DPDP Consent Ledger · Payment/SMS APIs · Optional AI Co-Pilot (Release 2+)

---

## 3. Stage-Wise Roadmap Summary (Stages 0–18)

* **Stage 0:** Product Discovery, Scope Finalization & Naming Glossary
* **Stage 1:** Complete School PRD, Exception Workflows & College Compatibility Rules
* **Stage 2:** System Architecture, Database ERD, Tenancy & Ledger Design
* **Stage 3:** UI/UX & Design System (Filament v5 + Custom PWA)
* **Stage 4:** Project Foundation, CI, Quality Gates & Zero-Downtime Tenant Migration Runner
* **Stage 5:** Core Platform, Security, RBAC, Maker-Checker Approvals & Audit Logging
* **Stage 6:** School & Academic Configuration
* **Stage 7:** Student, Parent, Staff, Dry-Run Excel Importer, Dynamic Certificates & 5-Step April Rollover Wizard
* **Stage 8:** Timetable, 7:30 AM Substitute Allocator & Offline-First Attendance PWA
* **Stage 9:** Zero-Mismatch Fees & Finance Engine (Immutable Double-Entry Ledger, Sibling Checkout, UPI Reconciliation, Tally Export)
* **Stage 10:** Homework & Learning Management
* **Stage 11:** Examination & Configurable Board Grading + Batch PDF Engine
* **Stage 12:** Communication, Prepaid Message Credit Wallet & User Portals (PWA)
* **Stage 13:** Advanced School ERP & Optional AI Co-Pilot
* **Stage 14:** College & University ERP (NEP/CBCS)
* **Stage 15:** Indian Education Integrations (UDISE+/APAAR/ABC/AISHE/DigiLocker) & DPDP Compliance
* **Stage 16:** SaaS Commercialization & Standalone Deployment
* **Stage 17:** Release Hardening, Testing & Security Audit
* **Stage 18:** Linux VPS Production Deployment & Pilot Launch

---

## 4. Historical Note

This Version 1.1 document is preserved read-only for architectural traceability. All active planning, documentation, and implementation follow **`docs/14-development-roadmap-v1.2.md`**.
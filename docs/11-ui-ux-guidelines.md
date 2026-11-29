# Indian Education ERP — UI/UX Guidelines & Design System (Stage 3)

**Document Stage:** Stage 3 (UI/UX, Multi-Panel & PWA Design Lock)  
**Canonical Terminology:** [`docs/00-glossary-and-conventions.md`](00-glossary-and-conventions.md)  
**Related Specs:** [`docs/05-role-permission-matrix.md`](05-role-permission-matrix.md) · [`docs/08-tenant-architecture.md`](08-tenant-architecture.md) · [`docs/10-api-documentation.md`](10-api-documentation.md)

---

## 1. Frontend Stack & Compatibility Verification

The presentation layer strictly uses open-source Laravel ecosystem tools with zero paid UI libraries (`Flux Pro` is prohibited):

- **Back-Office Panels:** **FilamentPHP v5** + **Livewire v4** + **Tailwind CSS v4.1+**
- **Parent, Student & Offline Teacher PWAs:** Custom **Livewire v4** + **Tailwind CSS v4.1+** + **Alpine.js** + **IndexedDB**
- **Asset & CSS Isolation Rule (Vite Entrypoints):**
  - Filament panel themes compile via isolated per-panel Vite CSS entrypoints (`resources/css/filament/super-admin/theme.css`, `resources/css/filament/tenant/theme.css`).
  - Custom PWA portals compile via separate Vite entrypoints (`resources/css/pwa.css`, `resources/js/pwa-attendance.js`, `public/sw.js`).
  - Never share mutable global CSS resets or unlayered Tailwind utility overrides between Filament v5 panels and the custom PWA.

---

## 2. Multi-Panel Architecture & Auth Guard Binding

| Panel / Surface | Route Prefix & Host | Auth Guard & Session Cookie | Primary Target Roles | Scoping Control |
| :--- | :--- | :--- | :--- | :--- |
| **Super Admin Panel** *(Central)* | `/platform` on `CENTRAL_DOMAIN` | `platform` (`platform_users`, `erp_central_session`) | `Super Admin` | Central DB only; zero routine Tenant PII |
| **School Admin Panel** | `/admin` on Tenant Host | `web` (`users`, `erp_tenant_session`) | `Organisation Admin`, `School Admin` | Top-bar `Campus` (`campus_id`) switcher |
| **Principal Panel** | `/principal` on Tenant Host | `web` (`users`, `erp_tenant_session`) | `Principal`, `Vice Principal / Academic Coordinator` | Institution-wide or assigned `campus_id`; Maker-Checker command center |
| **Accountant Panel** | `/accounts` on Tenant Host | `web` (`users`, `erp_tenant_session`) | `Accountant` | Assigned `campus_id`; counter & ledger workflows |
| **Teacher Panel** *(Web)* | `/teacher` on Tenant Host | `web` (`users`, `erp_tenant_session`) | `Class Teacher`, `Subject Teacher` | Assigned `Section` / `Subject` only |
| **Parent / Guardian Portal** *(PWA)* | `/portal/guardian` on Tenant Host | `web` / `sanctum` | `Parent / Guardian` (`guardian`) | Linked children (`guardian_student`) switcher |
| **Student Portal** *(PWA)* | `/portal/student` on Tenant Host | `web` / `sanctum` | `Student` (`student`) | Self (`student_enrollment_id`) only |
| **Teacher Offline Attendance PWA** | `/pwa/attendance` on Tenant Host | `web` + `sanctum` | `Class Teacher`, `Subject Teacher` | Minimal offline roster for assigned sections/slots |

*(Stage 14 Extension Hook: A dedicated `/college` Filament panel (`web` guard) attaches cleanly without altering Release 1 School panels.)*

---

## 3. Complete Release 1 MVP Screen Inventory (Stages 5–12)

### 3.1 Central Panel (`/platform`)
- **Platform Overview Dashboard:** Tenant health metrics, active plans, `/api/health` status widget (zero tenant PII).
- **Organisations & Tenants Resource:** Onboarding wizard, `TENANCY_MODE` metadata, domain/custom-domain bindings, feature flags (`tenant_feature_flags`), Stage 12 Message Credit Grants (`central_message_credit_allocations`).
- **Resumable Tenant Migration Console:** Batch trigger, live per-tenant status grid (`pending | running | completed | failed`), `--resume` trigger, sanitized SQL error log drawer.
- **Break-Glass Audit Console:** Time-bound diagnostic authorization generator linked to `platform_audit_logs`.

### 3.2 Tenant Back-Office Panels (`/admin`, `/principal`, `/accounts`, `/teacher`)
1. **Principal & Governance Screens (`/principal`, `/admin`):**
   - **Maker-Checker Approval Inbox (`ApprovalRequestResource`):** Unified approval queue showing side-by-side diff (`old` vs. `proposed` values), `maker_user_id`, mandatory `maker_reason`, and Approve/Reject action modal requiring `checker_reason` (`checker_user_id !== maker_user_id` enforced).
   - **Tamper-Evident Audit Log Viewer (`AuditLogResource`):** Read-only filterable timeline showing SHA-256 chain status (`Verified` badge), PII reveal history, and WORM export status.
2. **Academic Setup (`/admin`, `/principal`):**
   - **Boards & Grading Scales Builder:** Band editor (`DECIMAL(5,2)` min/max percentage, grade label, optional grade point).
   - **Configurable Academic Sessions & Terms:** Arbitrary `starts_on`/`ends_on` dates, term/semester ordering, Academic Period Lock controls.
   - **Classes (`AcademicUnit`), Sections, Subjects, SubjectGroups & `SubjectEnrollment` Matrix:** Core/stream elective assignment grid.
   - **Academic Calendar (`AcademicCalendarEvent`):** Holiday, PTM, and exam window planner.
3. **Admissions, Student, Staff & Lifecycle (`/admin`, `/principal`):**
   - **Admission Funnel (`AdmissionEnquiry` → `AdmissionApplication` → Admission Confirmation):** Document upload to tenant S3, `Guardian` linking, `AdmissionNumber` + `sr_number` allocation.
   - **2,000-Row Dry-Run Excel Importer Page:** Step 1 Upload & MIME/Aadhaar/Formula check → Step 2 Interactive Dry-Run Preview & Downloadable Row-Error CSV → Step 3 Chunked `Bus::batch` Commit Progress Bar.
   - **Student Profile (`StudentResource`):** Tabbed view (`Overview`, `Enrollments & Rollover History`, `SubjectEnrollments`, `Guardians`, `Fee Ledger Summary`, `Documents`, `Issued Certificates`) with **Masked PII** defaults (`apaar_id`, restricted demographics).
   - **Dynamic Certificate Template Builder & TC Clearance Screen:** WYSIWYG placeholder editor (`{{student_name}}`, `{{dob_in_words}}`, `{{sr_number}}`, `{{apaar_id}}`), live Dues Clearance check gate, and 1-click PDF issuance.
   - **5-Step Configurable Session Rollover Wizard:** Step 1 Pre-Flight Health → Step 2 Promote / Detain / Alumni Rules → Step 3 Arrear Carry-Forward Preview (`*_paisa`) → Step 4 `Bus::batch` Execution → Step 5 Closing Session Period Lock.
   - **Staff Management (`StaffMemberResource`):** Profile, qualifications, workload allocations, masked `pan_number`, bank details, and `EncryptedPaisaCast` salary drawer.
4. **Timetable & Attendance (`/admin`, `/principal`, `/teacher`):**
   - **Timetable Builder:** Visual weekly section/teacher grid with real-time clash prevention highlights.
   - **Configurable Substitute Allocator Page:** Daily leave queue + configurable shift/cutoff rules + ranked free-teacher list + **1-Click Assign Substitute** button.
   - **Attendance Registers & Leave Queue:** Daily/period marking, post-lock Maker-Checker edit request modal, staff attendance & `staff_leave_requests`.
5. **Fees & Double-Entry Finance (`/accounts`, `/principal`):**
   - **Fee Setup (`FeeHead`, `FeeStructure`, `FeeInstallment`)** & **Student Ledger Timeline:** Displays `fee_invoices`, immutable `fee_receipts`, and balanced `ledger_transactions`/`ledger_entries` (all formatted in `₹ 1,00,000.00`).
   - **Cashier Counter Collection Screen:** Multi-invoice/sibling payment capture (Cash, UPI QR/VA, Cheque, NEFT), instant printable receipt PDF, cheque bounce dishonour trigger.
   - **Reconciliation Exception Queue (`ReconciliationExceptionResource`):** Surfaces `timeout_mismatch`, `duplicate_payment`, `overpayment`, and `unmatched_virtual_credit` with Allocate-to-Advance or Maker-Checker Refund actions.
   - **Daily Counter Closing & 1-Click Tally Prime Export Page:** Denomination/mode reconciliation (`cash_paisa`, `upi_paisa`, `cheque_paisa`) + XML/Excel Tally voucher download + Financial Period Lock toggle.
6. **LMS, Examinations & Communication (`/teacher`, `/principal`, `/admin`):**
   - **Homework & Study Materials (`HomeworkAssignmentResource`):** Rich prompt, signed S3 attachment dropzone, submission review drawer.
   - **Exam Schedules, Marks Entry Grid & Post-Lock Grace/Re-eval Inbox:** Fast keyboard-tab marks grid (`DECIMAL(5,2)`), verification lock button, Maker-Checker marks modification workflow.
   - **Chunked 2,000-PDF Report Card Batch Monitor:** Live `Bus::batch` progress bar, chunk failure retry trigger, and signed-URL verification check.
   - **Circulars, PTM Scheduler & Consent-Aware Dispatch Monitor:** Bilingual English/Hindi composer, `MessageCreditLedger` balance meter, channel delivery breakdown (`Push → WhatsApp → DLT SMS`).

---

## 4. Custom Mobile-First PWA (`Livewire v4 + Tailwind v4.1+ + Alpine.js`)

### 4.1 Parent / Guardian Portal (`/portal/guardian`)
- **Persistent Family Switcher Header:** Switches cleanly across linked children (`guardian_student`) with badge indicators for unpaid dues or today's absence.
- **Unified Sibling Multi-Child Fee Checkout:** Checkboxes across children's pending `fee_invoices`, live total in `₹`, single UPI/gateway checkout button (`Idempotency-Key`), and instant receipt PDF downloads via signed S3 URLs.
- **Academic & Consent Views:** Monthly attendance calendar, homework & study material downloads, published report card signed-URL downloads, bilingual circulars, and **DPDP Consent Preferences Modal** (`parental_consents` toggles per category & channel).

### 4.2 Student Portal (`/portal/student`)
- Mobile-bottom-nav layout (`Home`, `Timetable`, `Homework`, `Results`, `Notices`): view daily schedule, upload `HomeworkSubmission` attachments (`tenants/{tenant_id}/lms/...`), track attendance percentage (`DECIMAL(5,2)`), and download published report cards.

### 4.3 Teacher Offline-First Attendance PWA (`/pwa/attendance`)
- **Persistent Sync Status Pill:**
  - `Online · Synced` (Green)
  - `Offline · X Batches Queued` (Amber)
  - `Syncing...` (Blue)
  - `Action Required · Server Conflict` (Red — opens Failed Sync Drawer)
- **Strict Non-PII Service Worker Caching Rule (Mandatory Security Guardrail):**
  - The PWA Service Worker (`public/sw.js`) caches **ONLY static app-shell assets** (Vite-built versioned `.js`/`.css`, PWA manifest, icons, and `Noto Sans` / `Noto Sans Devanagari` fonts).
  - The Service Worker **MUST NEVER cache** authenticated HTML views, Livewire AJAX responses, or `/api/v1/*` JSON responses—eliminating stale CSRF tokens and shared-device PII leakage.
- **IndexedDB Storage & Logout vs. `401/419` Lifecycle:**
  - Offline rosters (`{ student_enrollment_id, student_id, roll_number, full_name }`) and pending `OfflineSyncBatch` records (`client_sync_id` UUID) live strictly in **IndexedDB** (zero guardian phones, addresses, emails, APAAR IDs, or fees).
  - **Unexpected `401 / 419` Session Expiry:** Pauses background sync, displays a **non-destructive Inline Re-Authentication Modal**, **preserves all IndexedDB batches intact**, and resumes sync immediately after fresh login.
  - **Explicit User Logout:** Checks for pending unsynced batches (warns teacher to sync or discard before continuing) and **wipes all IndexedDB offline rosters and sync stores completely** upon logout confirmation.
- **Failed Sync Drawer (Server-Wins):** Displays rejected batches (`SERVER_SESSION_FINALIZED` + server timestamp), allowing the teacher to review their offline marks side-by-side, acknowledge dismissal, or click *"Request Correction"* to open a Maker-Checker request.

---

## 5. Bilingual Hindi/Devanagari PDF Rendering Lock

> [!CAUTION]
> **DomPDF Strictly Prohibited for Hindi/Devanagari:** Do NOT use `barryvdh/laravel-dompdf` for report cards, bilingual circulars, or dynamic certificates containing Hindi/Devanagari text, as DomPDF fails to shape Devanagari conjuncts (halants/matras) accurately.

- **Standardized PDF Engine:** **Headless Chromium via Spatie Browsershot** paired with system **`Noto Sans Devanagari`** and **`Noto Sans`** fonts for crisp bilingual English/Hindi typography, tabular INR numbers, and SVG/QR verification codes.
- **Lightweight Fallback:** **mPDF** may be used exclusively as a low-memory fallback for simple linear text documents if needed, never DomPDF.

---

## 6. Localization, Accessibility & Privacy UX Standards

- **Indian Formatting:** All currency displays convert `*_paisa` strictly via a shared formatter outputting `₹ 1,00,000.00` (`en-IN` grouping); dates render in `IST (Asia/Kolkata)` (`DD-MM-YYYY`, `hh:mm A`).
- **Themes & Accessibility:** Full Light & Dark mode tokens using Tailwind CSS v4.1+ `@theme` variables; WCAG 2.1 AA contrast (`≥ 4.5:1`), visible focus outlines, `44×44 px` minimum touch targets on mobile PWA, and Filament Global Search (`⌘K`).
- **Masked PII & Audited "View Full" Confirmation Modal UX:**
  - Sensitive fields (`apaar_id`, `pan_number`, `bank_account_number`, salary, restricted demographics `social_category`/`bpl_status`/`blood_group`, and scoped guardian contacts) display masked by default (`XXXX-XXXX-4821`).
  - Authorized roles see an inline **"View Full"** button; clicking opens a **Confirmation Modal** requiring a non-empty `reveal_reason` and displaying the notice: *"Accessing unmasked PII is recorded permanently in the tamper-evident SHA-256 audit log."* Only upon confirmation does `PiiRevealService` log the event and reveal the unmasked value temporarily in the view state.

# Indian Education ERP — School ERP Product Requirements Document (Release 1 MVP)

**Document Stage:** Stage 1 (Release 1 School ERP MVP: Stages 6–12)  
**Canonical Terminology:** [`docs/00-glossary-and-conventions.md`](00-glossary-and-conventions.md)  
**Platform Rules:** [`docs/01-master-prd.md`](01-master-prd.md) · **SLAs:** [`docs/00-product-vision.md`](00-product-vision.md)

---

## 1. Release 1 Scope Overview

This PRD governs all Release 1 K–12 School ERP modules implemented across **Stages 6–12**. Every workflow obeys strict `TenantConnection` isolation, `campus_id` multi-campus scoping, **`BIGINT` (`*_paisa`)** monetary storage, **`DECIMAL(5,2)`** non-monetary decimals, Maker-Checker dual control, SHA-256 hash-chained `AuditLog` entries, and zero raw Aadhaar storage.

---

## 2. Core Functional Workflows (Stages 6–12)

### 2.1 Configurable School & Academic Setup (Stage 6)
- **Institution & Campus Configuration:** Manage `Institution` metadata (affiliation number, UDISE code, logo, timezone `Asia/Kolkata`, English/Hindi locale settings) and multiple `Campus`es (`campus_id`).
- **Board & Configurable Academic Sessions:**
  - Define `Board` records (CBSE, ICSE, State Boards) and default grading associations.
  - Create **`AcademicSession`** records with arbitrary `starts_on` and `ends_on` dates (supports April–March, June–May, or institution-specific calendars) and `1..N` ordered **`Term`** records.
- **Academic Units, Sections & Subject Enrollments:**
  - Configure `AcademicUnit` (displayed as **Class** in School UI, e.g., Nursery–Class 12) and `Section`s per `Campus` and `AcademicSession`, including assigned `Class Teacher`.
  - Configure `Subject`s, `SubjectGroup`s, and student-level **`SubjectEnrollment`** (`subject_enrollments`) supporting Class 1–10 core bundles and Class 11–12 streams/elective choices without hardcoding Class-to-Subject ownership.
- **Academic Calendar, Promotion Rules & Period Locks:** Configure `AcademicCalendarEvent`s (holidays, PTM, exam schedules), class-wise promotion criteria, and session-level Academic/Financial Period Locks.

### 2.2 Admission-to-Result & Student Lifecycle Management (Stage 7)
- **End-to-End Admission Funnel:**
  1. `AdmissionEnquiry`: Capture prospective student lead, target `Campus`, `AcademicSession`, `AcademicUnit`, follow-up notes.
  2. `AdmissionApplication`: Convert enquiry or direct portal submission; upload verification documents to tenant-isolated S3 (`tenants/{tenant_id}/documents/...`).
  3. Verification & Fee Settlement: Verify eligibility/documents; confirm admission inside `DB::transaction()` which assigns unique **`AdmissionNumber`** (`admission_number`), permanent **`ScholarRegisterNumber`** (`sr_number`), creates the initial **`Enrollment`**, links/creates **`Guardian`** records (enabling sibling grouping across children), expands default `SubjectEnrollment`s, and calls `Finance` Service to generate initial **`FeeInvoice`** + **`LedgerEntry`** obligations.
- **Strict Student Lifecycle State Machine (`spatie/laravel-model-states`):**
  - Canonical states: `Enquiry → Applied → Verified → Admitted → Active → Promoted | Transferred | Alumni`.
  - Invalid state jumps (e.g., `Enquiry → Active` or `Transferred → Promoted` without documented re-admission) are rejected at the domain layer.
- **Secure 2,000-Row Dry-Run Excel Importer:**
  - Accepts `.xlsx`/`.csv` with strict MIME-type and file-size validation.
  - **CSV/Excel Formula Injection Prevention:** Sanitizes or rejects dangerous cell prefixes (`=`, `+`, `-`, `@`, `\t`, `\r`) before parsing/exporting.
  - **Dry-Run Mode (SLA ≤ 15 s for 2,000 rows):** Validates schema, duplicate `AdmissionNumber` / `sr_number` / `apaar_id_hash`, campus/class/section mappings, guardian phone syntax, and zero-raw-Aadhaar compliance, presenting a row/column error report before commit.
  - **Transactional Commit (SLA ≤ 60 s):** Commits verified batches via chunked `Bus::batch` with progress indicator.
- **Dynamic Certificate Engine:**
  - Placeholder-driven templates (`{{student_name}}`, `{{guardian_name}}`, `{{dob_in_words}}`, `{{admission_number}}`, `{{sr_number}}`, `{{apaar_id}}`, `{{udise_pen}}`, `{{last_class}}`, `{{leaving_reason}}`, `{{issue_date}}`) supporting **Transfer Certificate (TC)**, **Bonafide Certificate**, and **Character Certificate**.
  - Generates sequential certificate serial numbers, tamper-evident QR verification metadata, PDF stored in tenant S3, and `AuditLog` entry. Re-issuance or cancellation requires Maker-Checker approval.
- **Staff & Teacher Lifecycle:**
  - Onboard `StaffMember`s scoped to `Campus`(es), departments, qualifications, designations, encrypted PAN/bank/salary (`*_paisa`), and Class/Subject workload allocations.

### 2.3 Timetable, Substitute Allocator & Resilient Offline Attendance PWA (Stage 8)
- **Timetable Builder & Clash Detection:**
  - Manage `TimetableSlot`s per `Campus`, `AcademicSession`, and `Section`.
  - Automatically blocks teacher double-booking (same `StaffMember` scheduled in two sections at overlapping times) and room/section collisions.
- **Configurable Substitute Teacher Allocator:**
  - Institution configures shift timings, morning leave-reporting cutoffs, maximum substitution load per day/week, and ranking rules (same subject/class preference first, then least daily load).
  - When a `StaffMember` has approved leave or marked absent for a date, the allocator surfaces ranked available free teachers per `TimetableSlot` for **1-click `SubstitutionAssignment`** and dispatches alert notifications.
- **Daily & Period Student Attendance + Staff Attendance:**
  - Supports daily morning register (Class Teacher) and period-wise marking (Subject Teacher) plus staff attendance and leave workflow.
  - Post-cutoff or locked-date attendance edits require Maker-Checker approval (`Principal` / `Academic Coordinator`).
  - Triggers consent-aware absentee alerts to `Guardian`s after morning cutoff verification.
- **Resilient Offline-First Attendance PWA:**
  - **Minimal Offline Payload:** IndexedDB stores **ONLY** `{ student_id, enrollment_id, roll_number, student_name }` for the teacher's active sections/slots. Guardian phone numbers, addresses, emails, APAAR IDs, and fee data are **never** stored offline.
  - **Duplicate Sync Prevention:** Every offline batch generates a client UUID v4 `client_sync_id` stored in `offline_sync_batches`.
  - **Retry & Recovery:** Automatic exponential backoff on reconnect; HTTP `401`/`419` session-expiry pauses sync and prompts re-login **without clearing pending IndexedDB batches**.
  - **Server-Wins Conflict Resolution:** See Exception Workflow **E7** (§3.7).

### 2.4 Fees & Finance — Double-Entry Ledger & Reconciliation Engine (Stage 9)
- **Immutable Double-Entry Ledger (`BIGINT` `*_paisa`):**
  - Every financial event (`FeeInvoice` issuance, `FeeReceipt` payment, concession/scholarship, late fee, refund, security deposit adjustment, cheque bounce, `CreditNote`, `ReversalEntry`) creates balanced **`LedgerEntry`** rows (`SUM(debit_paisa) === SUM(credit_paisa)`) inside `DB::transaction()`.
  - **Absolute Immutability:** Posted `FeeReceipt` and `LedgerEntry` rows are **never updated or deleted**. Corrections occur strictly via Maker-Checker approved `ReversalEntry` or `CreditNote` rows.
- **Indian School Fee Workflows:**
  - Configurable `FeeHead`s, `FeeStructure`s per `Campus`/`AcademicSession`/`AcademicUnit`, flexible `FeeInstallment`s, automated late-fee rules, sibling discounts & concessions (Maker-Checker), partial payments.
  - **Single-Checkout Multi-Child Sibling Payment:** A `Guardian` linked to 2+ children views a unified due summary and completes **one single gateway/UPI payment**; on confirmation, the engine atomically splits and posts child-specific `FeeReceipt`s and `LedgerEntry` journals inside one `DB::transaction()`.
  - **Student-Specific UPI QR / Virtual Accounts (Sandbox-First):** Generates unique payment identifiers mapped directly to a student/family receivable account for zero-ambiguity bank reconciliation.
- **Payment Reconciliation & Exception Resolution Engine:**
  - Verifies gateway webhook HMAC signatures and unique `idempotency_key`s.
  - Tracks full payment states (`initiated → pending → captured | failed | abandoned | refunded | disputed`).
  - Prevents duplicate payment posting on concurrent clicks/webhooks; routes overpayments, unmatched credits, and timeout mismatches to **`ReconciliationException`** queue.
  - Runs scheduled gateway status-polling jobs plus manual accountant resolution tools.
- **Counter Closing, Tally Export & Period Lock:**
  - Daily Cash/UPI/Cheque **`CounterClosingReport`** per cashier and `Campus` with denomination/instrument tallying.
  - **1-Click Tally Prime XML/Excel Export** mapping `LedgerAccount`s cleanly to Tally vouchers/ledgers with exact rupee formatting (`amount_paisa / 100`).
  - **`FinancialPeriodLock`** blocks backdated financial mutations on closed dates/sessions unless unlocked via Principal Maker-Checker approval.

### 2.5 Homework & Learning Management (Stage 10)
- Teachers create `HomeworkAssignment`s targeted by `Campus`, `AcademicUnit`, `Section`, and `Subject` with due dates and study materials.
- File attachments upload to tenant-isolated S3 (`tenants/{tenant_id}/lms/...`) enforcing strict MIME-type allowlists, file-size caps, and time-limited signed download URLs.
- Students submit `HomeworkSubmission`s (text/files); teachers review, grade/comment, and view section-level completion reports.

### 2.6 Configurable Examinations & Chunked Batch Results (Stage 11)
- **Zero-Hardcoded Grading Engine (`GradingScale`):** Institution configures CBSE (e.g., 9-point A1–E2), ICSE, or State Board rules, weightages (periodic tests, internal/practical/theory splits using `DECIMAL(5,2)`), passing criteria, and grace rules per `Board`/`AcademicUnit`/`Term`.
- **Exam Operations:** Schedule `Exam` and `ExamSchedule` (`max_marks`, `pass_marks` `DECIMAL(5,2)`), enter `MarksEntry` (with absent/medical flags), verify and lock marks per subject/class.
- **Chunked Batch Report Card Generation (`ReportCardBatch`):**
  - Generates 2,000+ bilingual English/Hindi PDF report cards via chunked `Bus::batch` jobs (SLA **≤ 15 minutes** on 2 vCPU / 8 GB RAM VPS), showing live batch progress and supporting per-chunk retries.
  - Stores PDFs in tenant-isolated S3 and serves pre-generated files via signed URLs to sustain **800 concurrent active user sessions** on result day without on-the-fly rendering bottlenecks.

### 2.7 Consent-Aware Communication & Portals (Stage 12)
- School calendar (`AcademicCalendarEvent`), circulars/notices, PTM scheduling.
- Consent-aware routing (`Web/App Push → WhatsApp Business API → TRAI DLT SMS`) governed by `parental_consents`, real delivery tracking, approved templates, provider health, and Stage 12 `MessageCreditLedger` hard cap (billable WhatsApp/SMS halts at `0` credits).
- Mobile-responsive **Parent / Guardian Portal**, **Student Portal**, and **Teacher Mobile PWA**.

---

## 3. Mandatory Exception & Edge Workflows

Every exception workflow below MUST be implemented explicitly with transactional safety and full audit traceability:

### E1. Mid-Session Admission (Pro-Rata Fees & Partial Term Eligibility)
- **Trigger:** Student admitted after `AcademicSession.starts_on` (e.g., joining in October of an April–March session).
- **Flow:**
  1. Admission confirms `effective_join_on` date inside `Enrollment`.
  2. `Finance` calculates pro-rata fee obligations per `FeeHead` rule (e.g., annual/admission fees charged 100%, monthly/quarterly tuition fees billed only for remaining months/installments from `effective_join_on`). Optional manual adjustment creates a Maker-Checker `ConcessionRequest`.
  3. `Examination` marks prior completed `Exam`s as `exempt_mid_session` rather than `absent/fail`, calculating term aggregates only on eligible assessments per institutional rule.
- **Ledger & Audit Impact:** Posts prorated `FeeInvoice` + balanced `LedgerEntry` rows inside `DB::transaction()`. `AuditLog` records `effective_join_on` and proration rule applied.

### E2. Mid-Session TC / Dropout (Dues Clearance, Refund & State Transition)
- **Trigger:** Guardian applies for Transfer Certificate (TC) or student withdraws mid-session.
- **Flow:**
  1. `School Admin` initiates TC / Withdrawal request with `effective_leaving_on` date.
  2. **Dues Clearance Gate:** `Student` module queries `Finance` (`DuesClearanceService`) and future `Library`/`Transport` hooks to compute pending invoices, future unbilled/cancelled installments, and refundable `SecurityDeposit` balances.
  3. **Settlement Options:**
     - If net dues > 0: Guardian pays outstanding balance (posting `FeeReceipt`), OR `Principal` approves a Maker-Checker fee waiver (`ConcessionRequest` / `CreditNote`).
     - If refundable balance > 0 (e.g., security deposit or refundable advance): `Accountant` records refund payout (UPI/NEFT/Cheque) via Maker-Checker approval, posting debit/credit settlement `LedgerEntry` rows.
     - Unbilled future installments after `effective_leaving_on` are cancelled via offsetting `CreditNote` entries (never deleted).
  4. Once net balance = `0` (`balance_paisa === 0`) or Principal Maker-Checker waiver is approved, TC PDF is generated via Dynamic Certificate Engine and `Student` transitions to `Transferred`.
- **Ledger & Audit Impact:** Zero deletion of historical receipts/attendance/marks; future invoices offset via `CreditNote`; TC issuance and waiver logged in SHA-256 `AuditLog`.

### E3. UPI / Gateway Timeout & Duplicate / Overpayment Handling
- **Trigger:** Network drop during checkout, delayed webhook after timeout, double-click checkout, or multiple webhooks for the same gateway payment.
- **Flow:**
  1. **Checkout Idempotency:** Each checkout creates a `PaymentTransaction` with unique `idempotency_key`; duplicate clicks return the active pending session rather than charging twice.
  2. **Webhook Verification:** Incoming webhook verifies cryptographic signature and checks `gateway_payment_id` / `idempotency_key`. Already-captured payments return `200 OK` idempotently without re-posting `LedgerEntry` rows.
  3. **Timeout Reconciliation:** Scheduled polling job queries gateway status API for transactions stuck in `pending` beyond threshold (e.g., 10 minutes). If gateway reports `captured`, system reconciles and posts `FeeReceipt` + `LedgerEntry` atomically; if `failed`, transitions to `failed` and unlocks invoice for retry.
  4. **Duplicate / Overpayment Detection:** If two separate gateway payments succeed for the same `FeeInvoice`, the first settles the invoice and the second is **still recorded in `LedgerEntry`** (crediting a Student Advance / Suspense liability account) and automatically flagged in **`ReconciliationException`** so `Accountant` + `Principal` can allocate it to next month's invoice or process a Maker-Checker refund.
- **Ledger & Audit Impact:** Zero silent money drops; every received paisa is accounted for in double-entry `LedgerEntry` and surfaced in Reconciliation Exception Reports.

### E4. Cheque Bounce (Dishonour Reversal & Penalty)
- **Trigger:** Deposited cheque is returned unpaid by the bank (`ChequeReturned`).
- **Flow:**
  1. `Accountant` marks the cheque `FeeReceipt` as dishonoured with bank return reference and date (requires Maker-Checker verification if crossing day-closing lock).
  2. System **never deletes or edits** the original `FeeReceipt`. Instead, inside `DB::transaction()`, it posts a **`ReversalEntry`** reversing the original cash/bank debit and reinstating the student's receivable balance (`FeeInvoice` status returns to `unpaid`/`partial`).
  3. If institutional policy defines a cheque-bounce charge, system posts a new `FeeInvoice` / `LedgerEntry` for the bounce penalty `FeeHead`.
  4. Emits `ChequeBounced` event: alerts `Guardian` via consent-aware fallback and optionally flags the student profile to restrict future cheque payments.
- **Ledger & Audit Impact:** Full audit trail of receipt → dishonour reversal → bounce penalty; `CounterClosingReport` reflects dishonour on the clearing date.

### E5. Maker-Checker Fee Reversal / Credit Note
- **Trigger:** Wrong fee head posted, cashier entry error (wrong amount/payment mode), or approved post-billing fee reduction.
- **Flow:**
  1. `Accountant` submits an `ApprovalRequest` (`FeeReversal` or `CreditNote`) referencing the immutable `FeeReceipt` or `FeeInvoice` with mandatory `maker_reason`.
  2. `Principal` or authorized `School Admin` (strictly `checker_user_id !== maker_user_id`) reviews and approves/rejects with `checker_reason`.
  3. On approval, system atomically creates a `ReversalEntry` / `CreditNote` with offsetting `LedgerEntry` rows inside `DB::transaction()`, marking the original receipt visually as `Reversed (Ref #REV-...)` without altering its original row values.
- **Ledger & Audit Impact:** Zero `UPDATE`/`DELETE` on `fee_receipts` or `ledger_entries`; immutable link between original and reversal logged in `audit_logs`.

### E6. Post-Lock Marks Grace & Re-Evaluation
- **Trigger:** Marks already verified and locked (or report card published), and a student requests re-totaling/re-evaluation or Principal grants board-compliant grace marks.
- **Flow:**
  1. `Subject Teacher` or `Academic Coordinator` raises a `MarksModificationRequest` via the Maker-Checker engine specifying `old_marks` (`DECIMAL(5,2)`), `proposed_marks` (`DECIMAL(5,2)`), type (`re_evaluation`, `grace_marks`, `clerical_error`), and supporting remarks.
  2. `Principal` (or `Academic Coordinator` if `Subject Teacher` initiated and policy allows secondary checker; never self-approved) approves or rejects.
  3. On approval, `MarksEntry` updates atomically, previous/new scores are preserved in `marks_modification_requests` and `audit_logs`, and the student's report card is flagged `stale_regeneration_required` for re-publishing a revised versioned PDF.
- **Ledger & Audit Impact:** Old and new marks permanently traceable; SHA-256 `AuditLog` records actor, approver, reason, and timestamp.

### E7. Offline Attendance Sync Conflict (Server-Wins) & `401/419` Session-Expiry Recovery
- **Trigger:** Teacher marks attendance offline in the PWA while network is unavailable; upon reconnect, either (a) auth/CSRF session expired (`401`/`419`), or (b) an Admin/Teacher already submitted and finalized attendance for that `AttendanceSession` on the server.
- **Flow:**
  1. **Session Expiry (`401`/`419`):** PWA service worker intercepts `401`/`419`, halts sync retries, keeps all queued `OfflineSyncBatch` records **intact in IndexedDB**, and prompts inline re-login. After fresh authentication, queued batches auto-resume.
  2. **Duplicate Batch (`client_sync_id` match):** Server detects already-processed `client_sync_id` and returns `already_synced` idempotently; PWA marks local item synced.
  3. **Server-Wins Conflict:** If `AttendanceSession` is already finalized/locked by an earlier web/admin submission, server rejects the conflicting offline slot cleanly (never overwriting finalized server marks) and returns structured conflict metadata.
  4. **Failed Sync Drawer:** PWA moves rejected slots into a prominent **Failed Sync Drawer** showing teacher's offline marks vs. current server lock status so the teacher can acknowledge or submit a web Maker-Checker correction request if genuinely needed.
- **Audit Impact:** `offline_sync_batches` logs accepted/rejected counts and `client_sync_id` without exposing guardian PII offline.

### E8. Configurable Academic Session Rollover Wizard
- **Trigger:** Institution prepares transition from closing `AcademicSession` (e.g., `2026–27`) to next configured `AcademicSession` (`2027–28`, regardless of April–March or June–May dates).
- **Flow:**
  1. **Pre-Flight Check:** Verifies target `AcademicSession`, `Term`s, `AcademicUnit`s, and `Section`s exist; identifies students with incomplete marks/unapproved requests.
  2. **Dry-Run Preview:** Categorizes active students into:
     - **Promote** → Next `AcademicUnit` (with configurable section retention or reshuffle).
     - **Detain / Repeat** → Same `AcademicUnit` in the new session.
     - **Graduate / Alumni** → Terminal class (e.g., Class 10/12 pass-outs) transitions to `Alumni`.
  3. **Arrear Carry-Forward (`Finance` Interface):** Unpaid overdue balances (`balance_paisa > 0`) from the closing session are **carried forward as opening arrear invoices** in the new `AcademicSession` rather than altering closed-session invoices.
  4. **Atomic Execution & Lock:** Executes rollover in `Bus::batch` / `DB::transaction()` chunks, preserves full historical enrollments/marks/ledger in the closing session, and activates Academic + `FinancialPeriodLock` on the closed session.
- **Ledger & Audit Impact:** Zero cross-session ledger corruption; rollover summary and period locks recorded in `audit_logs`.

---

## 4. Privacy & Data Minimization Field Classification (Student & Guardian Forms)

| Field / Attribute | Classification | Storage & Security Rule | UI & Access Rule |
| :--- | :--- | :--- | :--- |
| **Raw 12-Digit Aadhaar Number** | **PROHIBITED** | **Never stored**, never transmitted, rejected in Excel imports and forms. | Not collected anywhere. |
| `admission_number`, `sr_number`, `full_name`, `date_of_birth`, `gender`, `campus_id`, `guardian` primary name & contact | **Mandatory (Core Institutional)** | Standard Tenant DB columns; phone/email scrubbed from app logs & offline IndexedDB. | Visible per campus/section role scope. |
| `apaar_id`, `udise_pen` | **Optional Statutory Identifiers** | `apaar_id` stored via Laravel `encrypted` cast + `apaar_id_hash` (HMAC-SHA256 blind index) + `apaar_verified_at`. | `apaar_id` masked by default; "View Full" logged in `audit_logs`. |
| **`social_category`** *(Gen/SC/ST/OBC/EWS)* | **Optional, Purpose-Based & Access-Restricted** | Nullable enum/string; never required for admission submission. Collected strictly for declared scholarship / UDISE+ compliance purpose. | Hidden from Teachers, Accountants, and Students; accessible only to School Admin / Principal / Compliance-authorized roles (masked/audited). |
| **`bpl_status`** *(Below Poverty Line / RTE EWS)* | **Optional, Purpose-Based & Access-Restricted** | Nullable boolean/metadata; never required for admission submission. Collected strictly for RTE/scholarship fee-concession eligibility. | Restricted strictly to School Admin, Principal, and Accountant (for verified concession processing); hidden from Teachers/Students. |
| **`blood_group`** | **Optional, Purpose-Based & Access-Restricted** | Nullable enum; collected strictly for campus medical emergency readiness. | Visible only to School Admin, Principal, and assigned Class Teacher (for emergency safety); hidden from Accountant/other staff. |
| Staff `pan_number`, `bank_account_number`, `salary_*_paisa` | **Confidential Payroll PII** | Laravel `encrypted` cast (+ `pan_number_hash` blind index) and `BIGINT` `*_paisa`. | Masked by default; "View Full" restricted to School Admin / Principal / authorized Accountant and logged in `audit_logs`. |

---

## 5. Module-by-Module Testable Acceptance Criteria

1. **Stage 6 (Academic Setup):** Creating a June–May `AcademicSession` with 3 `Term`s and Class 11 elective `SubjectEnrollment`s succeeds without touching any code/config constants; locking a session blocks non-approved edits.
2. **Stage 7 (Lifecycle, Importer & Certificates):**
   - Invalid Student state transition throws a domain exception.
   - 2,000-row Excel dry-run completes in ≤ 15 s, neutralizes/flags `=CMD|...` formula payloads, rejects raw 12-digit Aadhaar columns, and commits valid batches in ≤ 60 s.
   - TC generation fails if net dues `> 0` unless a Maker-Checker waiver is approved.
3. **Stage 8 (Timetable, Substitution & Offline PWA):**
   - Overlapping teacher `TimetableSlot` creation fails with clash error.
   - Offline PWA IndexedDB inspection confirms zero guardian phone/address fields; duplicate `client_sync_id` syncs idempotently; finalized server sessions reject late offline edits into Failed Sync Drawer; `401/419` preserves queued offline marks across re-login.
4. **Stage 9 (Double-Entry Fees & Reconciliation):**
   - Sibling multi-child single checkout generates separate child `FeeReceipt`s summing exactly to the gateway `amount_paisa` inside one `DB::transaction()`.
   - Attempting SQL/model update or delete on a posted `FeeReceipt` / `LedgerEntry` is blocked; cheque bounce and reversals create balanced offsetting `LedgerEntry` rows.
   - Tally XML/Excel export sums match `CounterClosingReport` to the exact paisa.
5. **Stage 10 (Homework/LMS):** S3 attachment upload rejects disallowed MIME types (e.g., `.exe`, `.php`) and enforces tenant path `tenants/{tenant_id}/...` with time-limited signed URLs.
6. **Stage 11 (Exams & Batch PDFs):** Changing board grading band configuration alters calculated grades with zero code changes; post-lock marks modification creates an `ApprovalRequest` requiring `checker_user_id !== maker_user_id`; 2,000 bilingual PDFs generate via `Bus::batch` within ≤ 15 min on 2 vCPU / 8 GB RAM VPS.
7. **Stage 12 (Comms & Portals):** Disabling WhatsApp consent routes fallback cleanly or skips WhatsApp; zero credit balance halts billable SMS/WhatsApp while Push notifications continue.

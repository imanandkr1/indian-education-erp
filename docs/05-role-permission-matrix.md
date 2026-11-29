# Indian Education ERP — Role-Permission, Maker-Checker & PII Reveal Matrix

**Document Stage:** Stage 1 (RBAC, Dual-Control & Privacy Access Specification)  
**Canonical Terminology:** [`docs/00-glossary-and-conventions.md`](00-glossary-and-conventions.md)  
**Enforced By:** `spatie/laravel-permission` + Module `Policies` + `IAM` Maker-Checker & Audit Engines

---

## 1. Canonical Roles & Scoping Boundaries

| Role Display Name | Canonical Slug | Plane & Scope | Operational Mandate & Strict Boundaries |
| :--- | :--- | :--- | :--- |
| **Super Admin** | `super_admin` | **Central Control DB** | Platform SaaS operator: tenant onboarding, subscriptions, feature flags, Stage 12 credit allocations, system `/health`. **Zero routine CRUD** over tenant student/guardian/marks/ledger data; emergency troubleshooting requires time-bound break-glass access recorded in Central + Tenant `AuditLog`. |
| **Organisation Admin** | `organisation_admin` | **Organisation / Multi-Campus** | Trust/society director overseeing consolidated multi-campus / multi-institution analytics, leadership governance, and cross-campus policies across their `Organisation`. |
| **School Admin** | `school_admin` | **Institution / Assigned `Campus`** | Institutional operations manager: academic structure setup, admissions, 2,000-row Excel imports, student/staff profiles, certificates, timetable configuration, fee setup oversight. Cannot self-approve own Maker-Checker requests. |
| **Principal** | `principal` | **Institution (All `Campus`es or Assigned)** | Head of institution and **primary Checker** in Maker-Checker workflows (approves fee concessions, receipt reversals, TC dues waivers, post-lock marks/attendance modifications, certificate cancellations, period unlocks). |
| **Vice Principal / Academic Coordinator** | `academic_coordinator` | **Institution / Assigned `Campus`** | Academic operations supervisor: timetable clashes, substitute teacher allocation, exam schedules, marks verification, **secondary Checker** for post-lock attendance and academic edits (where distinct from Maker). |
| **Accountant** | `accountant` | **Assigned `Campus`(es)** | Finance operator: fee collection (Cash/UPI/Cheque), daily counter closing, reconciliation exception triage, Tally Prime export, and **Maker** for concessions, reversals, credit notes, and refunds. Cannot approve own financial reversals. |
| **Class Teacher** | `class_teacher` | **Assigned `Section`(s) Only** | Section mentor: daily student attendance (web + offline PWA), assigned section student roster, report card remarks, PTM circulars. Cannot edit closed-period attendance or access fee ledgers/restricted financial PII. |
| **Subject Teacher** | `subject_teacher` | **Assigned `Subject` + `Section` Only** | Subject faculty: period-wise attendance, homework & LMS review, subject `MarksEntry` (pre-lock). Cannot view unrelated class rosters or financial records. |
| **Parent / Guardian** | `guardian` | **Linked `Student`s Only (`guardian_student`)** | Family portal user: view linked children's attendance, timetable, homework, published report cards, circulars; perform single-checkout multi-child sibling fee payments; manage `parental_consents` preferences. |
| **Student** | `student` | **Self Only (`student_id`)** | Learner portal user: view own timetable, attendance, circulars, published report cards; download study materials and upload `HomeworkSubmission`s. |

*(Release 2/3 roles—e.g., Librarian, Transport Coordinator, Hostel Warden, HR Manager, College Registrar/HOD—will be added in Stages 13–14.)*

---

## 2. Granular Module CRUD + Approve + Export Matrix

**Legend:** `C` = Create · `R` = Read (Scoped) · `U` = Update · `D*` = Soft/Draft Delete Only (never financial/audit rows) · `A` = Approve (Checker) · `E` = Export · `—` = Strictly Denied

| Functional Resource / Capability | `Super Admin` | `Organisation Admin` | `School Admin` | `Principal` | `Academic Coordinator` | `Accountant` | `Class Teacher` | `Subject Teacher` | `Guardian` | `Student` |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **Platform Tenants, Flags & Plans (Central)** | `C R U A E` | `R` *(own org)* | `—` | `—` | `—` | `—` | `—` | `—` | `—` | `—` |
| **Institution, Campus & Academic Config** | `—` | `R E` | `C R U` | `R U A` | `R U` | `R` *(fees view)* | `R` | `R` | `R` *(calendar)* | `R` *(calendar)* |
| **Users & RBAC Role Assignments** | `C R U` *(Central)* | `C R U` *(Org)* | `C R U` *(Tenant)* | `R A` | `—` | `—` | `—` | `—` | `—` | `—` |
| **Audit Logs (`audit_logs`)** *(Append-Only)* | `R E` *(Central)* | `R E` *(Org)* | `R` | `R E` | `—` | `R` *(Finance filter)* | `—` | `—` | `—` | `—` |
| **Admissions & 2,000-Row Excel Importer** | `—` | `R E` | `C R U D* E` | `R A E` | `R` | `R` *(fee check)* | `—` | `—` | `C R` *(own app)* | `—` |
| **Student Profiles & Enrollments** | `—` | `R E` | `C R U E` | `R U A E` | `R E` | `R` *(billing core)* | `R` *(section)* | `R` *(roster name/roll)* | `R` *(children)* | `R` *(self)* |
| **Dynamic Certificates (TC/Bonafide/Char.)** | `—` | `R` | `C R E` | `R A E` | `R` | `R` *(dues flag)* | `—` | `—` | `R` *(issued PDF)* | `R` *(issued PDF)* |
| **Configurable Session Rollover Wizard** | `—` | `R` | `C R U` | `R A` | `R U` | `R` *(arrears)* | `—` | `—` | `—` | `—` |
| **Staff Profiles & Subject Allocations** | `—` | `R E` | `C R U E` | `R U A E` | `R U` | `R` *(payroll view)* | `R` *(self)* | `R` *(self)* | `—` | `—` |
| **Timetable & Substitute Allocator** | `—` | `R` | `C R U E` | `R A E` | `C R U A E` | `—` | `R` *(section/self)* | `R` *(self)* | `R` *(child)* | `R` *(self)* |
| **Student Attendance (Daily/Period & PWA)** | `—` | `R E` | `C R U E` | `R A E` | `C R U A E` | `—` | `C R U` *(section)* | `C R U` *(period)* | `R` *(child)* | `R` *(self)* |
| **Staff Leave & Attendance** | `—` | `R E` | `C R U E` | `R A E` | `R A` | `R` *(leave view)* | `C R` *(self leave)* | `C R` *(self leave)* | `—` | `—` |
| **Fee Structures, Invoices & Billing** | `—` | `R E` | `R` | `R A E` | `—` | `C R U E` | `—` | `—` | `R` *(child due)* | `—` |
| **Fee Collection, Sibling Checkout & Receipts** | `—` | `R E` | `R` | `R E` | `—` | `C R E` *(no U/D)* | `—` | `—` | `C R` *(pay/PDF)* | `—` |
| **Concessions, Reversals & Credit Notes** | `—` | `R E` | `C R` *(Maker)* | `R A E` *(Checker)* | `—` | `C R E` *(Maker)* | `—` | `—` | `—` | `—` |
| **Reconciliation Exceptions & Tally Export** | `—` | `R E` | `R` | `R A E` | `—` | `C R U E` | `—` | `—` | `—` | `—` |
| **Homework & LMS Materials/Submissions** | `—` | `R` | `R` | `R` | `R E` | `—` | `C R U D*` | `C R U D*` | `R` *(child)* | `C R U` *(submit)* |
| **Exam Schedules & Grading Scales** | `—` | `R` | `C R U` | `R A` | `C R U A` | `—` | `R` | `R` | `R` *(schedule)* | `R` *(schedule)* |
| **Marks Entry & Post-Lock Modifications** | `—` | `R E` | `R` | `R A E` *(Checker)* | `C R A E` | `—` | `C R U` *(remarks)* | `C R U` *(pre-lock)* | `R` *(published)* | `R` *(published)* |
| **Batch 2,000-PDF Report Card Generation** | `—` | `R` | `C R E` | `R A E` | `C R E` | `—` | `R E` *(section)* | `—` | `R` *(child PDF)* | `R` *(own PDF)* |
| **Circulars, Consent & Message Credits** | `C R A` *(credit grant)* | `R` | `C R U E` | `R A` | `C R` | `R` *(fee alerts)* | `C R` *(section PTM)* | `—` | `R U` *(own consent)* | `R` *(notices)* |

> **Immutability Note:** No role—including `Super Admin` or `Principal`—has `U` (Update) or `D` (Delete) permission on posted `FeeReceipt`s, `LedgerEntry` rows, or `AuditLog` entries.

---

## 3. Explicit Maker-Checker Approval Rules (`ApprovalRequest`)

**Universal Rule:** `checker_user_id !== maker_user_id` is enforced unconditionally in code and database checks. Dual-role users cannot approve their own submissions.

| Workflow / Action | Allowed Maker Role(s) | Required Checker Role(s) | Mandatory Evidence & Atomic Effect |
| :--- | :--- | :--- | :--- |
| **Fee Concession / Scholarship / Waiver** | `Accountant`, `School Admin` | `Principal` | Reason + supporting document ref; posts `ConcessionRequest` + balanced `LedgerEntry` inside `DB::transaction()`. |
| **Posted Fee Receipt Reversal / Credit Note** | `Accountant`, `School Admin` | `Principal` | Original `FeeReceipt` ID + `maker_reason`; posts offsetting `ReversalEntry` / `CreditNote` + `LedgerEntry` (never edits/deletes original). |
| **Cheque Bounce Reversal (Post-Counter-Close)** | `Accountant` | `Principal` *(or `School Admin` if distinct from Maker)* | Bank return memo ref; posts dishonour reversal + optional bounce penalty invoice. |
| **Overpayment Refund Payout** | `Accountant` | `Principal` | Linked `ReconciliationException` ID + payout mode ref; debits Advance Suspense account atomically. |
| **Mid-Session TC Dues Waiver** | `School Admin`, `Accountant` | `Principal` | Unpaid `balance_paisa` summary + justification; unlocks TC issuance upon approval. |
| **Financial Period Lock / Temporary Unlock** | `Accountant`, `School Admin` | `Principal` | Justification + target window; logs unlock and auto-re-locks after window expires. |
| **Post-Cutoff / Locked Attendance Edit** | `Class Teacher`, `Subject Teacher`, `Academic Coordinator` | `Principal` *(or `Academic Coordinator` if Teacher initiated)* | Date/slot + old vs. new status; preserves audit trail of original mark vs. override. |
| **Post-Lock Marks Edit / Grace / Re-evaluation** | `Subject Teacher`, `Academic Coordinator` | `Principal` *(or `Academic Coordinator` if Teacher initiated)* | `old_marks`, `proposed_marks` (`DECIMAL(5,2)`), justification; flags report card `stale_regeneration_required`. |
| **Certificate Cancellation / Duplicate Re-issue** | `School Admin` | `Principal` | Serial number + cancellation/loss reason; invalidates old QR verification status. |
| **High-Privilege RBAC Role Escalation** | `School Admin`, `Organisation Admin` | `Principal` / `Organisation Admin` *(distinct user)* | Prevents unilateral elevation to `Principal` / `Accountant` / `School Admin`. |

---

## 4. Sensitive PII Reveal ("View Full") & Restricted Field Matrix

Sensitive identifiers and restricted demographics are **masked by default** across Filament tables, profile drawers, and API responses. Every click of **"View Full"** performs a policy check and writes an immutable SHA-256 `AuditLog` entry capturing `actor_id`, `role`, `student_id`/`staff_id`, `field_name`, `reveal_reason`, and timestamp.

| Sensitive Field / Group | Default UI Display | Roles Permitted Read (Masked) | Roles Permitted **"View Full" Reveal** (Audited) | Prohibited Roles (Completely Hidden) |
| :--- | :--- | :--- | :--- | :--- |
| **Raw 12-Digit Aadhaar** | **Never Collected** | None | **None (Prohibited Platform-Wide)** | All Roles |
| **`apaar_id`** *(Encrypted + Blind Index)* | Masked (`XXXX-XXXX-1234`) | `School Admin`, `Principal`, `Academic Coordinator`, `Class Teacher`, linked `Guardian` *(own child)* | `School Admin`, `Principal`, `Organisation Admin` *(compliance check)*, linked `Guardian` *(own child DPDP access)* | `Accountant`, `Subject Teacher`, unrelated staff/`Guardian`s |
| **`social_category`** *(Optional, Purpose-Based)* | Hidden / Masked Tag | `School Admin`, `Principal`, `Organisation Admin`, linked `Guardian` *(own child DPDP access)* | `School Admin`, `Principal` *(for UDISE+/scholarship verification only)*, linked `Guardian` *(own child)* | `Accountant`, `Class Teacher`, `Subject Teacher`, `Student` |
| **`bpl_status`** *(Optional, Purpose-Based)* | Hidden / Masked Flag | `School Admin`, `Principal`, `Accountant` *(fee waiver check)*, linked `Guardian` *(own child DPDP access)* | `School Admin`, `Principal`, `Accountant` *(with concession justification)*, linked `Guardian` *(own child)* | `Class Teacher`, `Subject Teacher`, `Student` |
| **`blood_group`** *(Optional, Purpose-Based)* | Masked / Emergency Tag | `School Admin`, `Principal`, `Class Teacher`, linked `Guardian` *(own child)*, `Student` *(self)* | `School Admin`, `Principal`, `Class Teacher` *(medical safety only)*, linked `Guardian` *(own child)* | `Accountant`, `Subject Teacher` |
| **Staff `pan_number`, `bank_account_number`, `salary_*_paisa`** | Masked (`XXXXX1234X` / `••••5678`) | `School Admin`, `Principal`, `Accountant` | `School Admin`, `Principal`, `Accountant`, Self (`StaffMember` own profile) | `Class Teacher` (others), `Subject Teacher` (others), `Guardian`, `Student` |
| **`Guardian` Phone / Email / Address** | Masked for non-essential staff (`+91 ••••••4321`) | `School Admin`, `Principal`, `Accountant`, `Class Teacher` *(assigned section)* | `School Admin`, `Principal`, `Accountant`, `Class Teacher` *(assigned section; logged)*, `Guardian` *(self)* | `Subject Teacher` *(no guardian contact export/reveal)*, unrelated `Guardian`s, other `Student`s |
| **Offline PWA IndexedDB Cache** | N/A (Local Browser Store) | `Class Teacher`, `Subject Teacher` *(only `student_id`, `enrollment_id`, `roll_number`, `student_name`)* | **Zero PII Reveal Offline** | All other fields prohibited offline |

*(Note: `Super Admin` has zero routine read or "View Full" access over any tenant PII listed above; emergency diagnostic access requires documented institutional approval and dual Central + Tenant break-glass `AuditLog` entries.)*

# Indian Education ERP — College & University PRD (Day-1 Schema Compatibility Rules)

> [!IMPORTANT]
> **Stage 1 Scope Boundary:** This document locks **ONLY the Day-1 Schema & Domain Compatibility Rules** required from Stage 2 onward so that Release 1 (School ERP MVP) never paints the platform into a K–12-only corner. **Full College & University workflows, NEP 2020 / CBCS academic rules, and the `App\Modules\College` implementation are explicitly deferred to Release 3 (Stage 14).**

**Document Stage:** Stage 1 (Compatibility Rules Lock)  
**Target Full PRD & Build:** Stage 14 (Release 3)  
**Canonical Terminology:** [`docs/00-glossary-and-conventions.md`](00-glossary-and-conventions.md)

---

## 1. Purpose of Day-1 Compatibility Rules

Indian K–12 schools (especially Senior Secondary Classes 11–12 with elective streams) and Indian colleges/universities under **NEP 2020** and **CBCS (Choice-Based Credit System)** share foundational domain abstractions (`Institution`, `Campus`, `AcademicSession`, `Term`, `AcademicUnit`, `Student`, `SubjectEnrollment`, `LedgerEntry`, `AuditLog`). By locking five non-invasive schema and abstraction rules before Stage 2 database modeling, Stage 14 can deliver full College/University ERP on the **same unified codebase and Tenant DB architecture** without destructive migrations or rewrites.

---

## 2. Locked Day-1 Schema & Domain Compatibility Rules

### Rule C1 — `subject_enrollments` Decoupling (No Hardcoded Class-to-Subject Ownership)
- **Rule:** A `Student`'s enrolled subjects **MUST NEVER** be inferred solely from `Class` (`AcademicUnit`) or `Section`.
- **Implementation Requirement (from Stage 2):** Maintain a dedicated **`subject_enrollments`** table linking an `Enrollment` (and optional `Term`) to individual `Subject`s (`student_id` / `enrollment_id`, `subject_id`, `term_id`, `enrollment_type` such as `core` / `elective` / `additional`, `status`).
- **Release 1 Usage:** Supports Class 1–10 core bundles auto-expanded from `SubjectGroup` and Class 11–12 stream/elective choices (e.g., PCM + Computer Science vs. PCB + Psychology).
- **Stage 14 Extension:** Directly supports NEP 2020 Major/Minor, Multidisciplinary, Ability Enhancement, and CBCS semester course registration without altering core student tables.

### Rule C2 — Generic `AcademicSession` & Variable `Term` Support
- **Rule:** Never hardcode an academic year to `April–March` or hardcode two fixed exam columns (`term1_marks`, `term2_marks`).
- **Implementation Requirement (from Stage 2):**
  - `academic_sessions` stores explicit `starts_on` and `ends_on` dates, `session_code`, and active/locked status.
  - `terms` is a child table of `academic_sessions` supporting `1..N` ordered terms (`term_type`: `annual`, `term`, `quarter`, `semester`, `trimester`) with independent start/end dates and lock flags.
- **Release 1 Usage:** Schools configure April–March (CBSE), June–May (State/ICSE), or custom sessions with 2 Terms or 3–4 assessment cycles.
- **Stage 14 Extension:** Colleges configure Odd/Even Semesters (Semester 1 through Semester 8/10) using the exact same `academic_sessions` + `terms` hierarchy.

### Rule C3 — Generic `AcademicUnit` & Multi-Campus (`campus_id`) Scoping
- **Rule:** Operational academic, attendance, timetable, fee, and exam tables must reference `campus_id` and generic `academic_unit_id` / `section_id` rather than school-specific hardcoded columns (`standard_1_to_12` enums).
- **Implementation Requirement (from Stage 2):**
  - `academic_units` includes `unit_type` (`class`, `programme`, `diploma`, `certificate`), `parent_unit_id` (nullable self-reference allowing `Programme → Semester/Year` nesting in Stage 14), `display_order`, and `board_id`.
  - `sections` represents School `Section` (e.g., `Class 10 - A`) in Release 1 and College `Batch` / `Division` in Stage 14.
- **Release 1 Usage:** School Filament UI and portals present `AcademicUnit` seamlessly as **Class** and `Section` as **Section**.
- **Stage 14 Extension:** `App\Modules\College` adds Faculties, Departments, Programmes, and Academic Bank of Credits (ABC) linkage cleanly atop `academic_units` and `campuses`.

### Rule C4 — Credit, Exam Component & SGPA/CGPA Extension Hooks
- **Rule:** Grading scales, subject definitions, and exam records must avoid K–12-only integer marks assumptions or hardcoded grading logic.
- **Implementation Requirement (from Stage 2):**
  - All mark, percentage, credit, and grade-point columns use **`DECIMAL(5,2)`** (never `TINYINT` or `FLOAT`).
  - `subjects` and `exam_schedules` accommodate nullable/extensible metadata (`credit_hours` `DECIMAL(5,2)` nullable, `component_type` e.g. `theory` / `practical` / `internal` / `external` / `project`).
  - `grading_scales` stores formula/band rules (min/max percentage or score, letter grade, optional `grade_point` `DECIMAL(5,2)` nullable, pass/fail flag).
  - `marks_entries` includes `attempt_number` (default `1`) and `is_backlog` (default `false`) hooks so Stage 14 supplementary/backlog exams attach cleanly without altering Release 1 school workflows.
- **Release 1 Usage:** Schools use percentage/letter-grade bands (CBSE 9-point, ICSE, State Boards) with `attempt_number = 1`.
- **Stage 14 Extension:** Higher-education SGPA/CGPA calculation engine consumes `credit_hours`, `grade_point`, internal/external split components, and backlog history cleanly.

### Rule C5 — Modular Financial & Lifecycle Extensibility
- **Rule:** Double-entry `LedgerEntry` (`BIGINT` `*_paisa`), `FeeHead`, `FeeInvoice`, and `Student` lifecycle states must remain data-driven rather than hardcoded to school tuition patterns.
- **Implementation Requirement (from Stage 2):**
  - `fee_heads` and `fee_structures` allow flexible frequency (`monthly`, `quarterly`, `term`, `semester`, `annual`, `one_time`) and arbitrary fee categories (exam fee, backlog fee, lab/hostel fee).
  - Student lifecycle states (`spatie/laravel-model-states`) remain extensible for Stage 14 states (e.g., `SemesterRegistered`, `Graduated`, `YearBack`).
  - College-specific entities (Faculties, Departments, Internships, Placements, Convocation Transcripts) will reside strictly inside `app/Modules/College/` in Stage 14 without mutating Release 1 school modules.

---

## 3. Deferred Scope (Moved to Stage 14 — Release 3)

The following items are **explicitly out of scope for Stages 1–13** and will be specified in full when expanding this document in **Stage 14**:
- Faculty, Department, and Programme governance workflows (AICTE/UGC/NAAC/NIRF structures).
- NEP 2020 / CBCS Credit Registration, Add/Drop windows, and ABC (Academic Bank of Credits) credit transfers.
- University Internal (CIA) + External (ESE) + Practical evaluation moderation, SGPA/CGPA computation, Backlog/ATKT registration, Grace ordinance rules, and Official Consolidated Transcripts.
- College Attendance eligibility thresholds (e.g., 75% condonation rules per course).
- Internships, Training & Placement cell, Campus recruitment drives, and Alumni degree verification.

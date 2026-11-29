# ADR-004: Zero Raw Aadhaar Storage, Blind-Indexed PII & DPDP Act 2023/2025 Governance

- **Status:** Accepted
- **Date:** 2026-11-29
- **Supersedes:** None
- **Related Docs:** [`docs/01-master-prd.md`](../01-master-prd.md) · [`docs/05-role-permission-matrix.md`](../05-role-permission-matrix.md) · [`docs/09-security-architecture.md`](../09-security-architecture.md)

---

## Context
Under India's **Digital Personal Data Protection (DPDP) Act 2023** and **DPDP Rules 2025** (notified 13 Nov 2025; Consent Manager provisions 13 Nov 2026; full Data Fiduciary obligations effective **13 May 2027**), K–12 schools handle sensitive children's data requiring Section 9 verifiable parental consent, strict data minimization, breach safeguards, and UIDAI Aadhaar compliance (which restricts raw Aadhaar collection/storage by non-authorized entities).

## Decision
1. **Zero Raw 12-Digit Aadhaar Storage:** Collecting, storing, importing, or transmitting raw 12-digit Aadhaar numbers is prohibited everywhere. Statutory student verification uses **APAAR ID** (`apaar_id`) and **UDISE PEN** (`udise_pen`) plus verification timestamps.
2. **Encryption at Rest + Deterministic HMAC-SHA256 Blind Indexes:**
   - Sensitive PII (`apaar_id`, `pan_number`, `bank_account_number`, `ifsc_code`, staff salary fields in `TEXT`) uses Laravel `encrypted` / `EncryptedPaisaCast` casts.
   - Searchable/unique encrypted fields maintain `CHAR(64)` deterministic HMAC-SHA256 blind indexes (`apaar_id_hash`, `pan_number_hash`) keyed by an isolated, versioned blind-index pepper.
3. **Optional, Purpose-Based, Access-Restricted Demographics:**
   - `social_category`, `bpl_status`, and `blood_group` on `students` are nullable, non-blocking during admissions, collected only for declared statutory/safety purposes, hidden from unauthorized roles, and subject to masked UI + SHA-256 audited **"View Full"** reveals.
4. **Tamper-Evident Audit Logging & Zero-PII Logs:**
   - `audit_logs` and `platform_audit_logs` use append-only SHA-256 hash chaining (`previous_hash` + `row_hash`) with external WORM S3/R2 export; Monolog processors scrub PII from logs, exceptions, and Horizon failed jobs; offline PWA IndexedDB caches only `{ student_enrollment_id, student_id, roll_number, full_name }`.
5. **DPDP Fiduciary–Processor Boundary:**
   - Educational Institution = **Data Fiduciary**; ERP Provider = **Data Processor** (under DPA; `Super Admin` has zero routine Tenant PII access).
   - `parental_consents` ledger remains architecturally distinct from future Stage 15 statutory DPDP Consent Manager integration endpoints.

## Alternatives Considered
- **Storing Masked/Partial Aadhaar (`XXXX-XXXX-1234`):** Rejected to eliminate UIDAI regulatory exposure entirely; APAAR ID and UDISE PEN meet CBSE/UDISE+ statutory reporting needs cleanly.
- **Unencrypted Searchable Columns:** Rejected because raw DB backups or compromised read replicas would expose statutory identifiers and payroll PII in plaintext.

## Consequences
- **Positive:** Built-in regulatory readiness ahead of the 13 May 2027 DPDP enforcement milestone, low breach blast radius, zero Aadhaar liability, and safe offline PWA usage on teachers' personal phones.
- **Trade-offs:** Exact-match lookups on `apaar_id` / `pan_number` must route through `*_hash` blind indexes (no `LIKE '%...%'` wildcard substring searches on encrypted columns), and blind-index key rotation requires running the tenant re-indexing job.

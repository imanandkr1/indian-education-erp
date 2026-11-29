# Indian Education ERP — Security, Cryptographic PII & DPDP 2027 Architecture

**Document Stage:** Stage 2 (Critical Security & Privacy Gate)  
**Canonical Conventions:** [`docs/00-glossary-and-conventions.md`](00-glossary-and-conventions.md) · [`docs/05-role-permission-matrix.md`](05-role-permission-matrix.md)  
**Related ADRs:** [`ADR-003`](adr/003-double-entry-ledger-and-reconciliation.md) · [`ADR-004`](adr/004-dpdp-privacy-and-zero-aadhaar-storage.md)

---

## 1. Authentication, Guard Isolation & Access Controls

### 1.1 Strict Central vs. Tenant Guard & Cookie Separation
Per [`docs/08-tenant-architecture.md`](08-tenant-architecture.md) §4, Central and Tenant authentication planes never share user tables, guards, session cookies, or caches:

| Control | Central Platform Guard (`platform`) | Tenant Web Guard (`web`) | Tenant API Guard (`sanctum`) |
| :--- | :--- | :--- | :--- |
| **Provider Table** | `platform_users` (`CentralConnection`) | `users` (`TenantConnection`) | `personal_access_tokens` + `users` (`TenantConnection`) |
| **Cookie / Token** | `erp_central_session` (strict `CENTRAL_DOMAIN`, `HttpOnly`, `Secure`, `SameSite=Lax`) | `erp_tenant_session` (strict current tenant host, zero wildcard `.domain` cookie) | Short-lived Bearer tokens scoped to abilities (`attendance:sync`, `guardian:read`, etc.) |
| **Redis Namespace** | `central:session:` · `central:spatie.permission.cache` | `tenant:{tenant_id}:session:` · `tenant:{tenant_id}:spatie.permission.cache` | `tenant:{tenant_id}:throttle:` |
| **2FA Enforcement** | Mandatory TOTP 2FA for all `Super Admin` accounts | Mandatory TOTP 2FA for `Organisation Admin`, `School Admin`, `Principal`, `Accountant` | Step-up OTP/2FA required on initial token issuance for staff |

### 1.2 Break-Glass `Super Admin` Governance
- `Super Admin` has **zero routine read/write access** to tenant Student, Guardian, Marks, or Finance data.
- Emergency diagnostic access requires an institutional support ticket / authorization flag, issues a time-limited (`≤ 60 minutes`) break-glass token, and writes linked entries to both Central `platform_audit_logs` and Tenant `audit_logs` (`break_glass_actor_id`).

### 1.3 RBAC & Segregation of Duties
- Enforced via `spatie/laravel-permission` + Module `Policies` checking `campus_id`, assigned `Section`/`Subject`, linked `guardian_student`, or self `student_id`.
- `approval_requests` enforces `checker_user_id <> maker_user_id` both in `IAM\Actions\ApproveRequestAction` and via a MySQL 8.4 `CHECK` constraint.

---

## 2. Cryptographic PII Protection & Zero Raw Aadhaar

### 2.1 Zero Raw Aadhaar Enforcement
- Raw 12-digit Aadhaar numbers are banned at every layer: no DB column, no FormRequest field, no Excel import column, no S3 filename, and automated CI checks scanning migrations/schemas for `aadhaar`/`aadhar`/`uidai`.
- Statutory identification uses encrypted `apaar_id` (`apaar_id_hash` blind index + `apaar_verified_at`) and `udise_pen` (`udise_pen_verified_at`).

### 2.2 Encryption Casts & Column Types (`TEXT` vs. `BIGINT`)
- **Laravel `encrypted` Cast (`TEXT` Columns):** `students.apaar_id`, `staff_members.pan_number`, `staff_members.bank_account_number`, `staff_members.ifsc_code`, `users.two_factor_secret`, `platform_users.two_factor_secret`, and `tenant_webhook_routes.encrypted_webhook_secret`.
- **Encrypted Monetary PII (`TEXT` Columns via `EncryptedPaisaCast`):** Because Laravel encryption produces Base64 JSON ciphertext, encrypted staff salary fields (`staff_members.encrypted_base_salary_paisa`, `encrypted_allowances_paisa`, `encrypted_gross_salary_paisa`) **MUST** use **`TEXT` columns**—never `BIGINT`. The custom cast validates integer paisa on write and decrypts to integer `int` paisa on authorized read.
- **Unencrypted Transactional Money (`BIGINT` `*_paisa`):** All fee, invoice, receipt, credit note, reversal, counter-closing, and double-entry ledger columns remain unencrypted signed **`BIGINT` (`*_paisa`)** for deterministic arithmetic and SQL balance verification.

### 2.3 Deterministic HMAC-SHA256 Blind Indexes & Key Rotation
- Searchable/unique encrypted columns pair with `CHAR(64)` blind-index columns (`apaar_id_hash`, `pan_number_hash`):
  - Computation: `hash_hmac('sha256', mb_strtolower(trim($canonicalValue)), $blindIndexPepper)` where `$blindIndexPepper` is isolated from `APP_KEY`.
  - **Key Rotation Strategy:** Versioned pepper support (`BLIND_INDEX_KEY_V1`, `BLIND_INDEX_KEY_V2`) with an optional `hash_key_version` metadata flag or staged Artisan re-indexing command (`tenants:rotate-blind-indexes`) that reads encrypted values and updates `*_hash` cleanly per tenant without downtime.

### 2.4 UI Masking, "View Full" Reveal & Zero-PII Logging
- Sensitive PII renders masked (`XXXX-XXXX-4821`) by default in Filament tables and API DTOs.
- Clicking **"View Full"** invokes `IAM\Services\PiiRevealService`: checks role authorization ([`docs/05-role-permission-matrix.md`](05-role-permission-matrix.md) §4), verifies optional restricted fields (`social_category`, `bpl_status`, `blood_group`) are accessed only for authorized purposes, and inserts an `audit_logs` record (`event_type = 'sensitive_pii_revealed'`).
- **Monolog PII-Scrubbing Processor:** Custom log tap/processor strips phone numbers (`+91...`/10-digit patterns), email addresses, street addresses, Bearer/Sanctum tokens, webhook secrets, APAAR IDs, PANs, bank account numbers, and salary figures from `laravel.log`, exception stack traces, and Horizon failed-job payloads.

---

## 3. Tamper-Evident Audit Log & Database Least Privilege

### 3.1 SHA-256 Hash-Chaining (`audit_logs` & `platform_audit_logs`)
- Every row computes:
  - `previous_hash`: `row_hash` of the immediately preceding audit record (`0` × 64 genesis seed for row #1), retrieved inside a serialized lock/transaction to prevent chain forks under concurrent writes.
  - `row_hash = hash('sha256', $previousHash . '|' . $canonicalJsonPayload . '|' . ($actorUserId ?? 'system') . '|' . $occurredAtUtcIso)`.
- **Chain Verifier & External WORM Backup:** A scheduled command (`php artisan audit:verify-chain`) validates every tenant's chain continuity and exports daily signed NDJSON batches to an external **Object-Lock / WORM S3 or Cloudflare R2** bucket (`audit-archive/{tenant_id}/YYYY-MM-DD.ndjson`).

### 3.2 Restricted MySQL 8.4 Privileges
- The runtime web/queue MySQL user is granted `SELECT, INSERT` (and explicitly **revoked** `UPDATE, DELETE, TRUNCATE`) on `audit_logs`, `platform_audit_logs`, `ledger_transactions`, `ledger_entries`, and `fee_receipts`. Any accidental SQL `UPDATE`/`DELETE` from application code fails at the MySQL engine level.

---

## 4. Input, File, Webhook & Offline Security Controls

| Attack Surface | Mandatory Controls |
| :--- | :--- |
| **2,000-Row Excel Importer** | Magic-byte MIME verification (`xlsx`/`csv` only), max file size cap, **CSV/Excel Formula Injection Neutralization** (prefixing or rejecting leading `=`, `+`, `-`, `@`, `\t`, `\r` in both imports and exports), strict validation against raw 12-digit Aadhaar columns, dry-run preview prior to commit. |
| **S3 Document & LMS Vault** | Private S3 bucket (`public` ACL blocked); server-side MIME allowlist (`pdf`, `jpg`, `jpeg`, `png`, `docx` — executables/HTML/SVG blocked); tenant prefix `tenants/{tenant_id}/...`; 5–15 minute time-limited pre-signed URLs. |
| **Payment & Comms Webhooks** | Raw HTTP body HMAC-SHA256 verification using tenant/platform encrypted secret **before** any Tenant DB write; replay window check (`≤ 300 s` where provider sends timestamp); unique `idempotency_key` enforcement. |
| **Offline Attendance PWA** | IndexedDB stores **only** `{ student_enrollment_id, student_id, roll_number, full_name }`; zero guardian contact/APAAR/fee PII cached offline; UUID `client_sync_id` deduplication; Server-Wins enforcement; `401/419` preserves unsynced records across re-auth. |

---

## 5. DPDP Act 2023 & DPDP Rules 2025 Readiness Architecture

- **Legal Role Boundary:**
  - **Educational Institution = Data Fiduciary** (owns notices, consent collection, grievance officer designation, and Data Principal decisioning).
  - **ERP Platform Provider = Data Processor** (executes processing solely under institutional DPA instructions).
- **Timeline & Technical Readiness (Target Compliance: 13 May 2027):**
  - **13 Nov 2025:** DPDP Rules notified.
  - **13 Nov 2026:** Consent Manager framework commenced — `parental_consents` (ordinary institutional communication & processing consent ledger) remains **architecturally decoupled** from statutory DPDP Consent Manager APIs (planned in Stage 15).
  - **13 May 2027:** Full Data Fiduciary readiness:
    1. **Section 9 Verifiable Parental Consent:** `parental_consents` tracks `guardian_id`, `student_id`, `policy_version`, `purpose_text`, `verification_method`, `granted_at`, and `revoked_at`.
    2. **Data Principal Rights:** Exportable personal data summary (Access), verified Correction workflow, Grievance ticketing, and selective Erasure/Anonymization (Stage 15) that anonymizes non-statutory personal contact data while preserving legally mandated `ScholarRegisterNumber`, issued TCs, and immutable double-entry `ledger_transactions`/`fee_receipts`.
    3. **72-Hour Breach Response SOP:** Incident detection via `audit_logs` / Horizon alerts → isolate compromised tenant/tokens → assess PII exposure (noting encrypted + blind-indexed design) → notify Institution (Data Fiduciary) immediately so statutory notifications to Data Protection Board / Data Principals meet regulatory timelines.

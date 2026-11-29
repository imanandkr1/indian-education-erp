# Indian Education ERP — REST API Specification (`/api/v1`)

**Document Stage:** Stage 2 (API Contract Lock for PWA, Offline Sync & Webhooks)  
**Canonical Conventions:** [`docs/00-glossary-and-conventions.md`](00-glossary-and-conventions.md) · [`docs/08-tenant-architecture.md`](08-tenant-architecture.md)

---

## 1. API Design Standards & Global Conventions

- **Base Prefix:** `/api/v1` (resolved on tenant domain/subdomain in SaaS mode, or institutional host in Standalone mode; webhook routes also support Central Pattern A/B routes documented in §4).
- **Authentication:** Laravel Sanctum Bearer token (`Authorization: Bearer <token>`) backed by the tenant DB's `personal_access_tokens` table (`sanctum` guard). Central `platform` cookies are rejected.
- **Payload & Monetary Rules:**
  - All JSON keys use `snake_case`.
  - All monetary values serialize as signed integer **`*_paisa`** (`amount_paisa`, `balance_paisa`). Never serialize currency as floats.
  - Marks/percentages serialize as fixed-scale strings or numbers matching `DECIMAL(5,2)`.
  - Timestamps use ISO-8601 UTC (`2026-11-29T16:00:00Z`); calendar dates use `YYYY-MM-DD`.
- **Standard JSON Envelopes:**
  - **Success:** `{ "status": "ok", "data": { ... }, "meta": { ... } }`
  - **Validation / Domain Error (Zero PII Echoed):** `{ "status": "error", "code": "VALIDATION_ERROR", "message": "...", "errors": { "field": ["..."] } }`
- **Rate Limits:**
  - Auth endpoints: `10 req/min` per IP + identifier.
  - Standard authenticated PWA endpoints: `120 req/min` per user/token.
  - Webhook endpoints: `300 req/min` burst-safe per tenant/provider.
- **Idempotency:** Mutating checkout and offline sync endpoints require `Idempotency-Key` header or `client_sync_id` / `idempotency_key` UUID in body.

---

## 2. Health, Authentication & Session Endpoints

### 2.1 System Readiness (`GET /api/health`)
- **Auth:** Public (rate-limited; returns zero tenant or PII data).
- **Response (`200 OK` / `503 Service Unavailable`):**
  ```json
  {
    "status": "ok",
    "checks": { "central_db": "up", "redis": "up", "queue_worker": "up" },
    "timestamp": "2026-11-29T16:00:00Z"
  }
  ```

### 2.2 Login, 2FA & Token Refresh
| Method & Path | Role / Auth | Request / Behavior | Response |
| :--- | :--- | :--- | :--- |
| `POST /api/v1/auth/login` | Public (Tenant host) | `{ "identifier": "email_or_phone", "password": "...", "device_name": "Teacher PWA" }` | `200`: `{ "requires_2fa": true, "challenge_token": "..." }` or Sanctum Bearer token + role/campus metadata |
| `POST /api/v1/auth/2fa/verify` | Challenge token | `{ "challenge_token": "...", "otp_code": "123456" }` | `200`: `{ "token": "...", "expires_at": "...", "user": { "id": 42, "roles": ["class_teacher"], "campus_ids": [1] } }` |
| `POST /api/v1/auth/refresh` | `sanctum` | Rotates active Sanctum token seamlessly without wiping PWA IndexedDB state | `200`: `{ "token": "...", "expires_at": "..." }` |
| `POST /api/v1/auth/logout` | `sanctum` | Revokes current token only | `204 No Content` |

---

## 3. Resilient Offline Attendance PWA API (`TimetableAttendance`)

### 3.1 Fetch Minimal Offline Roster (`GET /api/v1/attendance/offline-roster`)
- **Auth:** `sanctum` (`Class Teacher`, `Subject Teacher`, `Academic Coordinator`, `School Admin`).
- **Data Minimization Rule:** Strictly returns ONLY minimal roster data needed offline. **Guardian phones, addresses, emails, APAAR IDs, and fee data are NEVER included.**
- **Response (`200 OK`):**
  ```json
  {
    "status": "ok",
    "data": {
      "academic_session_id": 4,
      "sections": [
        {
          "section_id": 18,
          "campus_id": 1,
          "label": "Class 10 - A",
          "students": [
            { "student_enrollment_id": 401, "student_id": 312, "roll_number": "01", "full_name": "Aarav Sharma" },
            { "student_enrollment_id": 402, "student_id": 313, "roll_number": "02", "full_name": "Ananya Verma" }
          ]
        }
      ]
    }
  }
  ```

### 3.2 Idempotent Offline Batch Sync (`POST /api/v1/attendance/offline-sync`)
- **Auth:** `sanctum` (Teacher/Staff scope).
- **Request Body:**
  ```json
  {
    "client_sync_id": "9f8e7d6c-5b4a-4321-8765-1234567890ab",
    "campus_id": 1,
    "batches": [
      {
        "local_batch_key": "sec18-2026-11-29-daily",
        "section_id": 18,
        "attendance_date": "2026-11-29",
        "attendance_mode": "daily",
        "timetable_slot_id": null,
        "records": [
          { "student_enrollment_id": 401, "status": "present" },
          { "student_enrollment_id": 402, "status": "absent" }
        ]
      }
    ]
  }
  ```
- **Server-Wins Response (`200 OK`):**
  ```json
  {
    "status": "ok",
    "data": {
      "client_sync_id": "9f8e7d6c-5b4a-4321-8765-1234567890ab",
      "sync_outcome": "partial_conflict",
      "accepted": ["sec18-2026-11-29-daily"],
      "already_synced": [],
      "rejected_conflicts": [
        {
          "local_batch_key": "sec19-2026-11-29-daily",
          "section_id": 19,
          "attendance_date": "2026-11-29",
          "reason_code": "SERVER_SESSION_FINALIZED",
          "message": "Attendance already finalized on server by School Admin at 09:15 IST.",
          "server_finalized_at": "2026-11-29T03:45:00Z"
        }
      ]
    }
  }
  ```
- **`401 / 419` Session-Expiry Recovery Protocol:** If `POST /api/v1/attendance/offline-sync` returns HTTP `401` or `419`, the PWA service worker pauses background retries, retains every pending batch intact in IndexedDB, prompts inline re-login (`POST /api/v1/auth/login`), and resumes syncing automatically upon token renewal. Rejected entries populate the **Failed Sync Drawer**.

---

## 4. Sibling Fee Checkout & Webhook Ingestion APIs (`Finance` & `Communication`)

### 4.1 Single-Checkout Multi-Child Sibling Payment (`POST /api/v1/fees/checkouts/sibling`)
- **Auth:** `sanctum` (`Guardian` scoped strictly to linked `guardian_student` invoices).
- **Headers:** `Idempotency-Key: <uuid-v4>` (required).
- **Request Body:**
  ```json
  {
    "campus_id": 1,
    "payment_mode": "upi",
    "allocations": [
      { "student_id": 312, "fee_invoice_id": 901, "amount_paisa": 1250000 },
      { "student_id": 518, "fee_invoice_id": 904, "amount_paisa": 950000 }
    ]
  }
  ```
- **Response (`201 Created` / `200 OK` on idempotent retry):**
  ```json
  {
    "status": "ok",
    "data": {
      "payment_transaction_id": 7701,
      "idempotency_key": "...",
      "total_amount_paisa": 2200000,
      "provider": "razorpay",
      "gateway_order_id": "order_xyz123",
      "status": "initiated"
    }
  }
  ```

### 4.2 Transaction Polling (`GET /api/v1/fees/transactions/{id}/status`)
- **Auth:** `sanctum` (`Guardian` owner or `Accountant`/`Principal`).
- Returns current transaction status (`initiated | pending | captured | failed | abandoned`), linked child `fee_receipts` numbers, and signed receipt PDF download URLs once `captured`.

### 4.3 Incoming Webhook Endpoints (SaaS & Standalone)

| Endpoint | Resolution Pattern | Verification & Processing SLA |
| :--- | :--- | :--- |
| `POST /api/v1/webhooks/payments/{provider}/{tenant_uuid?}` | **Pattern A (Tenant domain or `{tenant_uuid}`)** or **Pattern C (Standalone)** | Reads raw HTTP body, fetches tenant's encrypted webhook secret from `tenant_webhook_routes`, verifies HMAC-SHA256 signature **before** opening/mutating Tenant DB, enforces `gateway_payment_id` idempotency, acknowledges in **`< 500 ms`** (`200`/`202`), posts `FeeReceipt` + balanced `ledger_transactions`/`ledger_entries` (or opens `reconciliation_exceptions` on overpayment/duplicate). |
| `POST /api/v1/webhooks/communications/{provider}` | **Pattern B (Central Aggregator Lookup)** or **Pattern C (Standalone)** | Verifies platform/provider HMAC signature (`X-Hub-Signature-256` for Meta WhatsApp / DLT DLR secret), maps `external_routing_key` (`phone_number_id` or `provider_message_id`) via Central `tenant_webhook_routes`, returns `< 500 ms`, and dispatches tenant-scoped job updating `message_dispatches` (and triggering fallback escalation if delivery failed). |

---

## 5. Parent / Guardian, Student & Teacher PWA Endpoints

| Endpoint | Roles Allowed | Purpose & Security Rule |
| :--- | :--- | :--- |
| `GET /api/v1/guardian/children` | `Guardian` | Lists linked children (`guardian_student`) + `student_enrollments` summary; `apaar_id` masked by default (`social_category`/`bpl_status` gated). |
| `GET /api/v1/guardian/fees/dues` | `Guardian` | Returns unpaid/partial `fee_invoices` in `*_paisa` across all linked children for single-checkout selection. |
| `GET /api/v1/guardian/fees/receipts/{id}/pdf` | `Guardian`, `Accountant` | Returns short-lived pre-signed S3 URL (`tenants/{tenant_id}/receipts/...`); checks receipt ownership. |
| `GET /api/v1/lms/homework` | `Student`, `Guardian`, `Class Teacher`, `Subject Teacher` | Lists section/subject `homework_assignments` with signed S3 attachment URLs. |
| `POST /api/v1/lms/homework/{id}/submit` | `Student` | Uploads `homework_submissions` to tenant S3 after MIME/size validation. |
| `GET /api/v1/results/report-cards` | `Student`, `Guardian` | Lists published `student_report_cards` and returns pre-generated **signed S3 PDF download URLs** (sustaining 800 concurrent active result-day sessions). |
| `GET /api/v1/calendar/events` · `GET /api/v1/circulars` | All Tenant Roles | Returns `academic_calendar_events` (from `Academic`) and bilingual `circulars` (from `Communication`). |
| `GET /api/v1/consents` · `PUT /api/v1/consents` | `Guardian` | Manages `parental_consents` opt-in/opt-out per child, category, and channel (`push`, `whatsapp`, `dlt_sms`) for consent-aware fallback and DPDP compliance. |

# Indian Education ERP — Multi-Tenant & Standalone Architecture

**Document Stage:** Stage 2 (Tenancy, Isolation & Webhook Resolution Specification)  
**Canonical Terminology:** [`docs/00-glossary-and-conventions.md`](00-glossary-and-conventions.md)  
**Related ADRs:** [`ADR-002`](adr/002-db-per-tenant-and-standalone-mode.md)

---

## 1. Database-per-Institution Tenancy Model (`stancl/tenancy` v3.x)

The platform uses strict **Database-per-Institution** isolation via `stancl/tenancy` v3.x:
- **Central Control DB (`CentralConnection`):** Stores platform-wide registry (`organisations`, `tenants`, `domains`, `subscription_plans`, `tenant_subscriptions`, `tenant_feature_flags`, `platform_users`, `platform_audit_logs`, `tenant_migration_runs`, `tenant_webhook_routes`).
- **Tenant Institution DB (`TenantConnection`):** Dedicated MySQL 8.4 LTS database per `Institution`.
  - **Zero `tenant_id` Columns in Tenant DB:** Tenant models NEVER use `BelongsToTenant` traits and Tenant DB tables NEVER store redundant `tenant_id` columns.
  - **Multi-Campus Scoping (`campus_id`):** Multiple campuses under the same `Institution` share that institution's Tenant DB, isolating campus data strictly via indexed `campus_id` foreign keys and Spatie/Policy scopes.

### Explicit Connection Enforcement
- Base central models extend `CentralModel` (`use CentralConnection;`).
- Base tenant models extend `TenantModel` (`use TenantConnection;`).
- Automated CI static/Pest checks reject any Tenant model lacking `TenantConnection` or containing `tenant_id` columns.

---

## 2. Unified SaaS + Standalone Toggle (`TENANCY_MODE=saas|standalone`)

Both deployment modes run from the **exact same codebase** (`config/tenancy_mode.php` reading `env('TENANCY_MODE', 'saas')`):

| Aspect | `TENANCY_MODE=saas` | `TENANCY_MODE=standalone` |
| :--- | :--- | :--- |
| **Request Tenant Resolution** | `InitializeTenancyByDomainOrSubdomain` resolves hostname from Central `domains` table; central domain serves `SuperAdmin` panel only. | Dedicated middleware resolves the single provisioned institutional `Tenant` record (`STANDALONE_TENANT_ID`) automatically for all non-central-admin web/API traffic. |
| **Database Connections** | Central DB holds multi-tenant registry + `platform_users`; Tenant DB switches dynamically per request/job. | Identical `CentralConnection` (single local registry row + platform config) and `TenantConnection` pointing to the dedicated institutional MySQL 8.4 DB. |
| **Feature Flags & Branding** | Controlled per tenant in Central `tenant_feature_flags`. | Controlled identically via the same `tenant_feature_flags` table (zero code `if ($standalone)` feature forks). |
| **Redis, Queues & S3 Paths** | `tenants/{tenant_id}/...` S3 prefix and `tenant:{tenant_id}:` Redis prefix. | Identical `tenants/{tenant_id}/...` S3 prefix and `tenant:{tenant_id}:` Redis prefix, enabling seamless standalone-to-SaaS migration if ever needed. |

---

## 3. Multi-Layer Isolation Bootstrappers

When tenancy initializes for a request, console command, or queued job, `stancl/tenancy` activates four mandatory isolation layers:

1. **MySQL Connection Bootstrapper (`DatabaseTenancyBootstrapper`):** Reconfigures the `tenant` database connection dynamically to `tenant_{slug}` and purges stale PDO connections on end-of-lifecycle (`TenancyEnded`).
2. **Redis Cache & Session Bootstrapper (`CacheTenancyBootstrapper`):** Tags/prefixes every Redis cache key with `tenant:{tenant_id}:` and namespaces Spatie Permission cache (`tenant:{tenant_id}:spatie.permission.cache`) so permission caches never bleed across tenants or into Central (`central:spatie.permission.cache`).
3. **Queue Context Bootstrapper (`QueueTenancyBootstrapper`):** Serializes `tenant_id` into every dispatched `Job` and `Bus::batch` payload and re-initializes the exact Tenant DB, cache prefix, and filesystem disk before `handle()` runs on Windows `queue:work` or Linux Horizon workers.
4. **S3 Filesystem Bootstrapper (`FilesystemTenancyBootstrapper`):** Scopes the `tenant_s3` disk root to `tenants/{tenant_id}/` (e.g., `tenants/{tenant_id}/documents/`, `tenants/{tenant_id}/lms/`, `tenants/{tenant_id}/report-cards/`). All file access uses time-limited signed S3 URLs; buckets remain completely private.

---

## 4. Central vs. Tenant Authentication Guard & Session Isolation

To guarantee Central `Super Admin` sessions never bleed into Tenant panels (and vice versa):

| Dimension | Central Platform Plane (`CentralConnection`) | Tenant Institution Plane (`TenantConnection`) |
| :--- | :--- | :--- |
| **Auth Guard Name** | `platform` | `web` (Filament & Livewire PWA) · `sanctum` (API tokens) |
| **Eloquent User Provider & Table** | `platform_users` (`PlatformUser` model using `CentralConnection`) | `users` (`User` model using `TenantConnection`) |
| **Filament Panel Binding** | `SuperAdminPanelProvider` (`->authGuard('platform')`, restricted exclusively to `CENTRAL_DOMAIN`) | `SchoolAdmin`, `Principal`, `Accountant`, `Teacher` panels (`->authGuard('web')`, restricted to tenant middleware) |
| **Session Cookie Name & Scope** | `erp_central_session` — `domain = CENTRAL_DOMAIN` (strict host-only, **never** wildcard `.domain.in`), `HttpOnly`, `Secure`, `SameSite=Lax` | `erp_tenant_session` — `domain = null` (strict current tenant host), `HttpOnly`, `Secure`, `SameSite=Lax` |
| **Redis Session Prefix** | `central:session:` | `tenant:{tenant_id}:session:` (isolated Redis keyspace) |
| **API Tokens (`sanctum`)** | Not issued for Tenant APIs (Central operators manage Central APIs only) | `personal_access_tokens` table lives inside **each Tenant DB**; tokens never validate across tenants |
| **Break-Glass Support Access** | Requires explicit institutional ticket/approval; creates a time-bound audited token/session logged in both `platform_audit_logs` and Tenant `audit_logs`. | Every diagnostic action during break-glass runs tagged with `break_glass_actor_id`. |

---

## 5. Incoming Webhook Tenant Resolution Strategy (Payment, WhatsApp & DLT SMS)

External gateways (Razorpay/Cashfree/PayU/UPI, Meta WhatsApp Business Cloud API, TRAI DLT SMS delivery callbacks) send HTTP POST webhooks asynchronously without browser session cookies. Every webhook MUST resolve the correct tenant and cryptographically verify authenticity **before** opening or writing to any Tenant DB financial/communication table.

### 5.1 Supported Resolution Patterns

| Pattern | Endpoint Shape | Applicable Providers & Modes | Resolution & Verification Flow |
| :--- | :--- | :--- | :--- |
| **Pattern A: Tenant-Host or Signed Tenant-Path Webhook** | `POST https://{tenant_domain}/api/v1/webhooks/payments/{provider}` **OR** `POST https://{api_domain}/api/v1/webhooks/payments/{provider}/{tenant_uuid}` | Payment gateways & UPI Virtual Accounts supporting per-merchant/per-checkout `notify_url` (`TENANCY_MODE=saas`) | 1. Resolve `Tenant` from Central DB (`domains` or `tenants.id`).<br>2. Fetch encrypted per-tenant webhook secret from Central/Tenant payment config (`tenant_webhook_routes` / `tenant_settings`).<br>3. Verify HMAC-SHA256 signature + replay timestamp over raw HTTP body **before** any business write.<br>4. Initialize `TenantConnection` and dispatch idempotent `ProcessPaymentWebhookAction`. |
| **Pattern B: Central Aggregator Lookup Webhook** | `POST https://{api_domain}/api/v1/webhooks/{provider}` | Single-callback providers (e.g., Meta WhatsApp Cloud API single app webhook using `phone_number_id`, or shared SMS DLR using `provider_message_id`) | 1. Verify platform/app HMAC signature (`X-Hub-Signature-256` / provider secret) over raw HTTP body.<br>2. Look up `tenant_id` in Central DB `tenant_webhook_routes` (indexed by `provider`, `external_routing_key` e.g. `phone_number_id` or `merchant_id`).<br>3. Return HTTP `200`/`202` in `< 500 ms` and dispatch `QueueTenancyBootstrapper`-scoped job to update `message_dispatches` or `payment_transactions` inside the resolved Tenant DB. |
| **Pattern C: Standalone Single-Institution Webhook** | `POST https://{institution_domain}/api/v1/webhooks/{provider}` | `TENANCY_MODE=standalone` | 1. Resolve the single configured standalone `Tenant` record.<br>2. Verify per-institution encrypted webhook secret via HMAC-SHA256 over raw body.<br>3. Execute identical idempotent Tenant handler. |

> [!CAUTION]
> **Webhook Security Invariant:** Unverified webhooks (missing/invalid HMAC signature or unmapped `tenant_id`) MUST return HTTP `401`/`403`/`404` immediately without initializing `TenantConnection` or touching `ledger_transactions` / `payment_transactions`.

---

## 6. Resumable Tenant-Wise Migration Runner State Machine

```mermaid
stateDiagram-v2
    [*] --> Pending: Batch Created (tenant_migration_runs)
    Pending --> Running: Lock Tenant & Acquire Advisory Lock
    Running --> Completed: All Pending Migrations Passed
    Running --> Failed: DDL Error (Log Sanitized Error; Isolate Tenant)
    Failed --> Running: Admin Runs --resume (Skip Completed Tenants)
    Completed --> RolledBack: Explicit down() Verification / Approved Rollback
```

- **Advisory Lock:** Acquires a MySQL `GET_LOCK("migrate_tenant_{id}", 5)` so two deployment pods never migrate the same Tenant DB concurrently.
- **Per-Tenant Isolation:** If Tenant #14 fails on an index conflict, Tenants #1–13 stay committed and Tenants #15–50 continue (or halt cleanly per `--stop-on-error` flag), while Tenant #14 records exact migration filename and sanitized SQL state in `tenant_migration_runs`.
- **Mandatory `down()` Testing:** Every migration includes an explicit `down()` method verified in CI (`migrate` → `migrate:rollback` → `migrate`).

---

## 7. Mandatory Cross-Tenant Isolation Test Invariants (Stage 5+ Gate)

Every PR touching tenancy, queries, cache, queues, storage, or auth MUST pass PestPHP isolation tests proving:
1. Tenant A HTTP/Sanctum request cannot read or mutate Tenant B records even by guessing sequential IDs.
2. Central `platform` session cookie is rejected by all Tenant Filament panels and Tenant APIs.
3. Redis cache keys and `Bus::batch` jobs triggered by Tenant A never read or write Tenant B data.
4. S3 signed URLs generated for Tenant A never resolve objects inside `tenants/{tenant_b_id}/`.
5. Webhook signed with Tenant A secret is rejected when targeting Tenant B's endpoint.

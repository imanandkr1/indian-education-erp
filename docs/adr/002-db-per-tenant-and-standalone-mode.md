# ADR-002: Database-per-Institution Tenancy (`stancl/tenancy` v3.x) & Unified Standalone Mode

- **Status:** Accepted
- **Date:** 2026-11-29
- **Supersedes:** None
- **Related Docs:** [`docs/07-database-erd.md`](../07-database-erd.md) · [`docs/08-tenant-architecture.md`](../08-tenant-architecture.md)

---

## Context
Indian schools and trusts adopt ERPs via two commercial models: multi-tenant SaaS subscriptions and dedicated single-institution standalone servers (`On-Premise / Dedicated VPS`). Maintaining separate codebases creates divergence bugs, while single-database multi-tenancy (`tenant_id` on every table) amplifies catastrophic cross-school data-leak risk, complicates Indian DPDP data erasure/portability, and makes large `2,000`-student backups and restores brittle.

## Decision
1. **Database-per-Institution (`stancl/tenancy` v3.x):**
   - **Central Control DB (`CentralConnection`):** Houses `organisations`, `tenants`, `domains`, subscriptions, feature flags, `platform_users`, `platform_audit_logs`, `tenant_webhook_routes`, and `tenant_migration_runs`.
   - **Tenant Institution DB (`TenantConnection`):** Dedicated MySQL 8.4 LTS DB per `Institution`. Tenant tables **never** carry `tenant_id` columns or `BelongsToTenant` traits.
2. **Multi-Campus via `campus_id`:** Multi-campus institutions share one institutional Tenant DB scoped strictly by `campus_id`.
3. **Unified `TENANCY_MODE=saas|standalone`:** Both SaaS and Standalone run through the **exact same tenant-aware middleware, `TenantConnection`, Redis prefixing (`tenant:{tenant_id}:`), `QueueTenancyBootstrapper`, and S3 prefixes (`tenants/{tenant_id}/...`)**, resolving the single institutional tenant automatically when `TENANCY_MODE=standalone`.
4. **Central vs. Tenant Auth Guard Isolation & Webhook Routing:** Central `Super Admin` uses the `platform` guard (`platform_users`, `erp_central_session` cookie on `CENTRAL_DOMAIN`), strictly isolated from Tenant `web`/`sanctum` guards (`users`, `erp_tenant_session`). Incoming webhooks verify HMAC-SHA256 signatures via `tenant_webhook_routes` before mutating Tenant DBs.
5. **Resumable Tenant-wise Migration Runner:** Because MySQL 8.4 DDL (`CREATE`/`ALTER`) performs implicit commits, tenant migrations execute one tenant at a time with `tenant_migration_runs` checkpoints, per-tenant failure isolation, `--resume` support, and mandatory tested `down()` methods.

## Alternatives Considered
- **Single-Database Shared Schema (`tenant_id` scoping):** Rejected due to higher blast radius on missed global scopes, noisy-neighbor locking during batch PDF/Excel imports, and complex tenant export/deletion.
- **Separate Standalone Codebase:** Rejected because bug fixes, security patches, and Stage 15 DPDP controls would require maintaining two diverging repositories.

## Consequences
- **Positive:** Near-zero cross-institution SQL leakage risk, effortless per-school backup/restore drills, isolated S3/Redis namespaces, and trivial standalone-to-SaaS onboarding.
- **Trade-offs:** Schema rollouts across many SaaS tenants require disciplined migration orchestration, satisfied by our Resumable Tenant-wise Migration Runner and mandatory PestPHP `down()` + cross-tenant isolation tests.

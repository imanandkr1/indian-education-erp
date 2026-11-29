# Indian Education ERP — Local Setup, Production Deployment & DR Guide

**Document Stage:** Stage 3 (Environment, Build Bootstrap & Operations Blueprint)  
**Canonical Architecture:** [`docs/06-system-architecture.md`](06-system-architecture.md) · [`docs/08-tenant-architecture.md`](08-tenant-architecture.md) · [`docs/11-ui-ux-guidelines.md`](11-ui-ux-guidelines.md)

---

## 1. Windows Local Development Setup (Stage 4+ Target)

All local development on Windows must match Linux VPS runtime semantics (`MySQL 8.4 LTS`, `PHP 8.3+`, `Redis`, `Queue` isolation) without requiring platform forks.

### 1.1 Required Local Toolchain
1. **PHP 8.3+ (64-bit NTS):** Required extensions enabled in `php.ini`: `pdo_mysql`, `mbstring`, `intl`, `bcmath`, `gd`, `fileinfo`, `zip`, `openssl`, `curl`, plus `php_redis` PECL DLL (or Predis).
2. **Composer 2.x & Node.js LTS (20/22 LTS):** Exact package versions pinned in `composer.lock` and `package-lock.json` before Stage 4 coding completes.
3. **MySQL 8.4 LTS:** Local instance running on `127.0.0.1:3306` with `utf8mb4_unicode_ci`.
   - Create a central DB (`erp_central`) and grant the local migration user `CREATE`, `ALTER`, `DROP`, `REFERENCES`, and `ALL PRIVILEGES` on `erp_central` and `erp_tenant_%.*` so `stancl/tenancy` can auto-provision tenant databases.
4. **Redis (via WSL2 Ubuntu or Docker Desktop):**
   - Docker example: `docker run -d --name erp-redis -p 6379:6379 redis:7-alpine`
5. **Queue Worker (Windows Alternative to Horizon):**
   - Laravel Horizon requires POSIX/PCNTL (Linux only). On Windows local dev, execute identical `Bus::batch` jobs via:
     `php artisan queue:work redis --queue=high,default,notifications --tries=3`
6. **Headless Chromium for Local Bilingual PDFs:**
   - Install Google Chrome / Edge + Node Puppeteer so Spatie Browsershot renders Hindi/Devanagari PDFs locally using the exact same HTML/CSS pipeline as production (`BROWSERSHOT_CHROME_PATH` in `.env`).
7. **Local Multi-Tenant Hostnames (`C:\Windows\System32\drivers\etc\hosts`):**
   - Map `127.0.0.1 central.erp.test` (Central `SuperAdmin` panel) and `127.0.0.1 vidya.erp.test` / `127.0.0.1 dps.erp.test` (Tenant portals) to verify cross-tenant cookie/guard isolation and both `TENANCY_MODE=saas` and `TENANCY_MODE=standalone` locally.

---

## 2. Stage 4 Safe Repository Initialization Procedure

> [!WARNING]
> Do NOT run `composer create-project` directly inside `d:\indian-education-erp\` because the repository already contains `.git/`, `AGENTS.md`, `README.md`, and `docs/`.

When Stage 4 is approved, bootstrap Laravel 13 non-destructively:
1. Scaffold Laravel 13 into a sibling temporary directory (`composer create-project laravel/laravel ../erp-laravel13-temp "^13.0"`).
2. Copy the framework files (`app/`, `bootstrap/`, `config/`, `database/`, `public/`, `resources/`, `routes/`, `storage/`, `tests/`, `artisan`, `composer.json`, `package.json`, `vite.config.js`, `.env.example`, `.gitignore`) into `d:\indian-education-erp\` **excluding `.git/` and never overwriting `AGENTS.md`, `README.md`, or `docs/`**.
3. Merge any project-specific rules into `.gitignore`, verify `git status` shows existing `docs/` intact, and delete `../erp-laravel13-temp`.
4. Install and lock core packages (`filament/filament:^5.0`, `livewire/livewire:^4.0`, `stancl/tenancy:^3.x`, `spatie/laravel-permission`, `spatie/laravel-model-states`, `spatie/browsershot`, `laravel/sanctum`, `laravel/horizon`, plus dev quality tools `pestphp/pest`, `larastan/larastan`, `laravel/pint`), Tailwind CSS v4.1+, and Vite/Puppeteer packages.

---

## 3. Linux VPS Production Architecture (Baseline: 2 vCPU / 8 GB RAM)

Designed for a baseline production node (e.g., Hostinger KVM 2 — Ubuntu 24.04 LTS, 2 vCPU, 8 GB RAM, NVMe SSD):

### 3.1 OS Hardening & Web Proxy
- **Firewall & SSH:** UFW allowing ports `22`, `80`, `443` only; SSH key-only login (`PasswordAuthentication no`); Fail2ban active; automatic security updates enabled.
- **Reverse Proxy (Caddy or Nginx + PHP 8.3+ FPM):**
  - **Caddy** (recommended for SaaS custom domains) provides automatic Let's Encrypt TLS for `CENTRAL_DOMAIN`, wildcard subdomains, and validated tenant custom domains via an internal `/internal/caddy/allow-domain` endpoint querying Central `domains`.
  - **PHP 8.3+ FPM Tuning (8 GB RAM):** `pm = dynamic`, `pm.max_children = 20`, `pm.start_servers = 4`, `pm.min_spare_servers = 2`, `pm.max_spare_servers = 8`, `opcache.enable=1`, `opcache.memory_consumption=256`, `opcache.validate_timestamps=0`.

### 3.2 MySQL 8.4 LTS Production Tuning & Least-Privilege Roles
- **Memory & Durability (`my.cnf`):** `innodb_buffer_pool_size = 2560M` (2.5 GB leaves safe headroom for PHP-FPM, Redis, Horizon, and Chromium PDF workers), `innodb_log_file_size = 512M`, `max_connections = 150`, `binlog_expire_logs_seconds = 604800` (7-day binary logs for PITR option).
- **Mandatory Two-Role DB Privileges:**
  - **`erp_migrator` (Deploy/CLI Only):** Holds DDL rights (`CREATE`, `ALTER`, `DROP`, `INDEX`, `REFERENCES`) plus Central `CREATE DATABASE` used exclusively by `php artisan tenants:migrate-resumable`.
  - **`erp_runtime` (Web & Horizon Workers):** Holds `SELECT, INSERT, UPDATE, DELETE` on mutable operational tables, and **STRICTLY `SELECT, INSERT` ONLY** (explicitly revoking `UPDATE`, `DELETE`, `TRUNCATE`) on append-only tables (`audit_logs`, `platform_audit_logs`, `ledger_transactions`, `ledger_entries`, `fee_receipts`) across Central and Tenant schemas.

### 3.3 Redis, Supervisor, Laravel Horizon & Scheduler
- **Redis (`redis.conf`):** `maxmemory 512mb`, `maxmemory-policy noeviction` (protecting queue jobs from silent eviction), AOF persistence (`appendonly yes`).
- **Supervisor + Laravel Horizon:**
  - Managed via `/etc/supervisor/conf.d/erp-horizon.conf` running `php /var/www/erp/artisan horizon`.
  - Worker pools calibrated for 8 GB RAM:
    - `high` queue (`3` processes): webhooks, OTPs, offline attendance sync.
    - `default` queue (`2` processes): 2,000-row Excel commits and chunked 50-student Browsershot PDF batches (capped at `2` workers so concurrent Chromium renders never exhaust 8 GB RAM).
    - `notifications` queue (`2` processes): Push, WhatsApp Cloud API, and TRAI DLT SMS dispatchers.
- **Laravel Scheduler Cron:** `* * * * * www-data php /var/www/erp/artisan schedule:run >> /dev/null 2>&1` executing:
  - Every 5 min: pending payment gateway reconciliation poller.
  - Nightly: `php artisan audit:verify-chain` + signed NDJSON export to external Object-Lock/WORM S3/R2 bucket.

### 3.4 Bilingual Hindi/Devanagari PDF Dependencies (Ubuntu 24.04 LTS)
Per [`docs/11-ui-ux-guidelines.md`](11-ui-ux-guidelines.md) §5, **DomPDF is strictly prohibited** for Hindi/Devanagari documents. Provision **Headless Chromium (Browsershot)** and Devanagari system fonts on Ubuntu 24.04 LTS:

- **Chromium & Shared Libraries:**
  `chromium-browser` (or official Google Chrome / Playwright Chromium) plus `libnss3`, `libatk1.0-0`, `libatk-bridge2.0-0`, `libcups2`, `libdrm2`, `libxkbcommon0`, `libxcomposite1`, `libxdamage1`, `libxfixes3`, `libxrandr2`, `libgbm1`, `libasound2t64`, `libpango-1.0-0`, `libcairo2`.
- **Hindi / Devanagari System Fonts:**
  `fonts-noto-core`, `fonts-noto-extra`, `fonts-lohit-deva`, `fontconfig` (refresh cache with `fc-cache -fv` and verify with `fc-list | grep -i devanagari`).
- **Lightweight Fallback:** `mpdf/mpdf` with `NotoSansDevanagari` TTF may serve simple text notices/receipts when avoiding Chromium startup overhead.

### 3.5 S3 Storage, WORM Audit Archive & PII-Safe Monitoring
- **Primary Institutional S3 / Cloudflare R2 Bucket:** Private ACLs, Server-Side Encryption (SSE-S3/KMS), tenant isolation under `tenants/{tenant_id}/...`, accessed exclusively via short-lived pre-signed URLs.
- **External Append-Only Audit Bucket (WORM / Object Lock):** Separate S3/R2 bucket (`audit-archive/{tenant_id}/YYYY-MM-DD.ndjson`) configured with **Compliance/Governance Object Lock** so neither app credentials nor compromised VPS root keys can overwrite historical `audit_logs`.
- **Monitoring:** External synthetic probe polling `GET /api/health` every 60 s; error tracking configured with mandatory PII scrubbing filters matching [`docs/09-security-architecture.md`](09-security-architecture.md).

---

## 4. SaaS vs. Standalone `.env` Configuration Matrix

Both modes run identical code controlled exclusively via environment configuration:

| Environment Variable | `TENANCY_MODE=saas` | `TENANCY_MODE=standalone` |
| :--- | :--- | :--- |
| `TENANCY_MODE` | `saas` | `standalone` |
| `CENTRAL_DOMAIN` | `admin.erp.example.in` | `admin.school.edu.in` *(or disabled if CLI-only central)* |
| `STANDALONE_TENANT_ID` | `null` | `<uuid-of-single-institution-tenant>` |
| `DB_CONNECTION` | `central` *(switches dynamically to `tenant`)* | `central` *(auto-binds single `tenant` DB)* |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `redis` | `redis` |
| `CENTRAL_SESSION_COOKIE` | `erp_central_session` | `erp_central_session` |
| `TENANT_SESSION_COOKIE` | `erp_tenant_session` | `erp_tenant_session` |
| `BLIND_INDEX_KEY_V1` | `<isolated-32-byte-secret>` | `<isolated-32-byte-secret>` |
| `FILESYSTEM_DISK` | `s3` | `s3` *(or MinIO S3-compatible local/NAS)* |

---

## 5. Resumable Migration Runbook & Backup/DR Drill SOP

### 5.1 Zero-Drift Tenant Migration Release Runbook
1. **Pre-Deploy Snapshot:** Capture automated Central DB + all Tenant DB dumps (`mysqldump --single-transaction --routines --triggers`) and upload encrypted snapshots off-site.
2. **Pause Workers & Pull Release:** Pause Horizon queues (`php artisan horizon:pause`), deploy tagged release, run `composer install --no-dev --optimize-autoloader`, build Vite assets (`npm ci && npm run build`).
3. **Central Migrations First:** Execute `php artisan migrate --database=central --force` using `erp_migrator`.
4. **Resumable Tenant Migrations:** Execute `php artisan tenants:migrate-resumable` using `erp_migrator`.
   - If a tenant fails mid-batch due to MySQL 8.4 DDL constraints, completed tenants remain intact and `tenant_migration_runs` records the isolated failure without exposing PII.
   - Resolve the conflicting constraint on the failed tenant and resume cleanly with `php artisan tenants:migrate-resumable --resume --batch={uuid}`.
5. **Resume & Smoke Check:** Run `php artisan horizon:terminate`, `php artisan config:cache`, and verify `GET /api/health` returns `200 OK`.

### 5.2 Backup & Disaster Recovery Drill SOP (`RPO ≤ 24 h`, `RTO ≤ 2 h`)
Executed prior to Stage 18 pilot launch and quarterly thereafter:
1. Provision a clean staging VPS / isolated recovery environment.
2. Restore latest encrypted Central DB dump, target Tenant DB dump, and S3/R2 WORM audit archive.
3. Verify database integrity and immutability:
   - Run `php artisan audit:verify-chain` → must return **100% chain valid**.
   - Run trial-balance verification query on `ledger_entries` → `SUM(debit_paisa) === SUM(credit_paisa)` across all `ledger_transactions`.
4. Measure total wall-clock elapsed time from recovery start to healthy `/api/health` + verified Filament login (**must be `≤ 2 hours`**) and record sign-off in operations log.

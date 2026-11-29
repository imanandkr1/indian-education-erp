# ADR-001: Pure PSR-4 Modular Monolith, FilamentPHP v5 & Livewire v4 PWA

- **Status:** Accepted
- **Date:** 2026-11-29
- **Supersedes:** None
- **Related Docs:** [`docs/04-module-hierarchy.md`](../04-module-hierarchy.md) · [`docs/06-system-architecture.md`](../06-system-architecture.md)

---

## Context
Indian Education ERP encompasses 15 tightly interacting institutional domains (Admissions, Academics, Timetable/Attendance, Double-Entry Finance, LMS, Examinations, Communication, plus future Release 2/3 modules) deployed both on a baseline **2 vCPU / 8 GB RAM** VPS and via local Windows development. We need strong domain boundaries without distributed network complexity, fragile third-party module loaders, or dual-codebase SPA overhead.

## Decision
1. **Pure PSR-4 Modular Monolith (`app/Modules/{ModuleName}/`):** Organize all 15 business domains under `app/Modules/{ModuleName}/` (`Actions`, `Services`, `Models`, `Events`, `Listeners`, `Policies`, `DTOs`, `Providers`) with explicit `{ModuleName}ServiceProvider` registration in `bootstrap/providers.php`.
2. **Boundary Enforcement:** Cross-module operations requiring ACID consistency invoke explicit Service/Action interfaces inside `DB::transaction()`; decoupled side effects emit immutable Laravel Events (`ShouldDispatchAfterCommit`). Direct cross-module table queries/mutations are strictly forbidden.
3. **Hybrid Presentation Layer:**
   - **Back-Office Panels:** Open-source **FilamentPHP v5 + Livewire v4 + Tailwind CSS v4.1+** (`SuperAdmin` on Central `platform` guard; `SchoolAdmin`, `Principal`, `Accountant`, `Teacher` on Tenant `web` guard).
   - **Mobile/Family Surfaces:** Custom **Livewire v4 + Tailwind CSS v4.1+ + Alpine.js PWA** for Parent/Guardian Portal, Student Portal, and Teacher Resilient Offline Attendance (`IndexedDB` + `client_sync_id`).

## Alternatives Considered
- **Microservices:** Rejected due to high operational overhead, distributed transaction complexity across Admission/Finance/TC clearances, and poor fit for a 2 vCPU / 8 GB RAM pilot VPS.
- **`nwidart/laravel-modules`:** Rejected to avoid package-upgrade lock-in on Laravel 13 and FilamentPHP v5 auto-discovery friction; pure PSR-4 namespaces give full modularity with zero external runtime risk.
- **React/Vue SPA + Separate API Backend + Paid UI Kits (e.g., Flux Pro):** Rejected to maximize delivery speed, eliminate duplicate validation/auth surfaces, and rely strictly on open-source Laravel ecosystem stacks.

## Consequences
- **Positive:** Atomic `DB::transaction()` guarantees across Admission → FeeInvoice → LedgerEntry and Maker-Checker approvals; clean 15-module separation ready for Stage 13–14 expansions; single unified VPS runtime.
- **Trade-offs:** Developers must strictly respect module boundaries (`Policies`, Service contracts, zero cross-table queries) enforced via code review and architecture tests in Stage 4+.

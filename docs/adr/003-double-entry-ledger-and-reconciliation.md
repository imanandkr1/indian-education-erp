# ADR-003: Append-Only Double-Entry Ledger (`BIGINT` `*_paisa`) & Reconciliation Engine

- **Status:** Accepted
- **Date:** 2026-11-29
- **Supersedes:** None
- **Related Docs:** [`docs/02-school-prd.md`](../02-school-prd.md) · [`docs/07-database-erd.md`](../07-database-erd.md)

---

## Context
School fee accounting in India involves partial payments, sibling multi-child checkouts, mid-session pro-rata billing, TC security deposit refunds, cheque bounces, UPI/gateway timeouts, duplicate webhook deliveries, concessions, and Tally Prime exports. Mutable receipt rows or floating-point/`DECIMAL` inconsistencies cause silent rounding drift, audit failures, and irreconcilable daily cash counters.

## Decision
1. **Strict `BIGINT` Paisa Monetary Storage (`*_paisa`):**
   - Every unencrypted monetary column (fees, invoices, receipts, payments, concessions, credit notes, reversals, counter closings, ledger rows) uses signed **`BIGINT`** stored in **paisa** (1 INR = 100 paisa).
   - `FLOAT`, `DOUBLE`, and `DECIMAL` are strictly banned for currency (`DECIMAL(5,2)` is reserved exclusively for marks, percentages, attendance rates, and future academic credits).
   - Encrypted salary PII (`staff_members.encrypted_*_salary_paisa`) uses **`TEXT`** columns via a custom `EncryptedPaisaCast` because ciphertext cannot be stored in `BIGINT`.
2. **Balanced Journal Grouping (`ledger_transactions` + `ledger_entries`):**
   - Every financial posting creates one parent `ledger_transactions` header (`campus_id`, `reference_type`, `reference_id`, `posted_at`, `created_by`) and ≥ 2 child `ledger_entries` legs inside `DB::transaction()`.
   - Each `ledger_entries` row enforces non-negative single-sided amounts via MySQL `CHECK ((debit_paisa > 0 AND credit_paisa = 0) OR (credit_paisa > 0 AND debit_paisa = 0))`, and `PostLedgerTransactionAction` enforces `SUM(debit_paisa) === SUM(credit_paisa)` per `ledger_transaction_id`.
3. **100% Append-Only Immutability:**
   - Posted `fee_receipts`, `ledger_transactions`, and `ledger_entries` never undergo `UPDATE` or `DELETE` (enforced both in domain policies and MySQL user `GRANT` restrictions).
   - Corrections, cheque bounces, and fee adjustments post strictly via Maker-Checker approved `reversal_entries` or `credit_notes` linked to new offsetting `ledger_transactions`.
4. **Idempotent Payment Reconciliation Engine:**
   - Checkout and webhook ingestion enforce unique `idempotency_key` and `(provider, gateway_payment_id)` constraints, verify HMAC signatures before Tenant DB writes, poll pending timeouts, support atomic single-checkout multi-child sibling splitting (`payment_transaction_allocations`), and surface overpayments/mismatches in `reconciliation_exceptions`.

## Alternatives Considered
- **Mutable Receipt/Invoice Rows (`UPDATE amount_paid` / `DELETE` mistake):** Rejected as non-auditable and incompatible with Indian school audit and Tally Prime reconciliation requirements.
- **`DECIMAL(12,2)` Currency Columns:** Rejected in favor of integer `*_paisa` arithmetic to eliminate mixed-scale ambiguity across PHP, JSON APIs, and SQL ledger sums.

## Consequences
- **Positive:** Exact paisa-level accounting integrity, zero silent overpayment drops, clean Tally XML/Excel mapping, and deterministic auditability across closed academic sessions (`financial_period_locks`).
- **Trade-offs:** UI/export layers must consistently use a dedicated Money formatter (`amount_paisa / 100` with Indian `₹1,00,000.00` formatting) and cashiers must follow Maker-Checker flows rather than editing mistakes in place.

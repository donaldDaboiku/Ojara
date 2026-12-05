# ỌJÀRA Build Pack: Project Rules and Phase Prompts

GITSYSTEMNG · Version 1 · 29 November 2026

## How to use this pack

1. Save **Part A** as `AGENTS.md` (or `CLAUDE.md`, or your IDE's rules file) in the repo root. It is permanent and applies to every task.
2. Save **Part B** as `docs/accounting-rules.md`. The agent must follow it for every posting.
3. Paste **one phase prompt at a time** (Parts C and D). Do not start the next phase until you have reviewed the gate report and approved it.
4. Marketing, pricing and pilot strategy are deliberately not here. They are for you, not the coding agent.
5. Prompts for Phases 2 to 10 are written one at a time, using what the earlier phases actually produced.

## Phase map

| Phase | Name | Scope | Gate to proceed |
| --- | --- | --- | --- |
| 0 | Voice and extraction spike (runs beside Phase 1) | Measure speech-to-text and extraction accuracy on real Nigerian English and Pidgin | Go/no-go report meets thresholds, or a fallback is chosen |
| 1 | Foundation and ledger core | Repo, auth, tenancy, roles, onboarding, idempotency, audit, ledger engine | All acceptance tests green |
| 2 | Core commerce slice | Products, units, customers, sales (cash, credit, partial), customer payments, expenses, cashbook, opening balances, daily summary, typing forms | Ledger reconciles; subledgers match control accounts |
| 3 | Purchases and stock | Suppliers, purchases with transport allocation, weighted-average costing, adjustments, stocktake, low-stock, receipts and invoices (PDF), profit, cash-flow and debt reports | **Pilot A**: 5 to 10 friendly businesses, typing only |
| 4 | Offline PWA | Dexie queue, sync, conflicts, sync status | Offline test matrix passes |
| 5 | AI assistant (text) | Proposals, intents, entity matching, confirm and reject, audit, quotas | Accuracy targets met on the golden set |
| 6 | Voice, OCR, barcode | Recording, transcription, edit UI, queued clips, receipt OCR, barcode | Phase 0 thresholds met in real use |
| 7 | **Pilot B** | 20 to 30 businesses, measurement, fixes | Retention and willingness-to-pay evidence |
| 8 | Subscriptions and admin | Paystack, plans, AI quotas, grace periods, super admin with audited access | Payments reconcile |
| 9 | Advanced modules | Jobs, appointments, advanced staff roles, branches and transfers, consolidated reports | Module tests green |
| 10 | Android and launch | Capacitor, notifications, WhatsApp reminders, security review, backup and restore | No critical or high issues open |

---

# Part A: Project Rules (AGENTS.md)

## A1. Product and identity

ỌJÀRA by GITSYSTEMNG is a voice-first, AI-assisted business management platform for Nigerian small businesses (retail first, then services and jobs). Tagline: "Your Business. Your Voice. Your Growth."

- User-facing text uses ỌJÀRA with diacritics. Code identifiers, packages, URLs, database names and file names use `ojara`.
- Never use the name TalkBiz anywhere.
- Use plain language. Users have little accounting or technical knowledge.
- Every essential action must also work without AI.

## A2. Fixed stack

- **Backend:** Laravel (latest stable) on PHP 8.3+, MySQL 8 (InnoDB), Sanctum personal access tokens, Pest for tests, Larastan, Pint. Modular monolith with no microservices.
- **Structure:** `app/Domain/<Module>/{Models,Actions,Services,Policies,Events,DTOs}`. Controllers stay thin. Use FormRequests and API Resources.
- **Frontend:** React, TypeScript (strict), Vite, CSS Modules, TanStack Query for online-only server data, Zustand for UI state, React Hook Form and Zod, Recharts. Dexie is the single local store for offline entities (Phase 4).
- **AI:** OpenAI behind interfaces in `App\Contracts\Ai` (`SpeechToText`, `IntentExtractor`, `ReceiptReader`). Model names come from config or env, never hardcoded. Keys stay on the backend.
- **Android:** Capacitor, from Phase 10.
- **Money:** `DECIMAL(19,4)` for amounts and unit costs. `DECIMAL(18,4)` for quantities. Use a Money value object with a decimal library, never floats. Money in JSON is a string.
- **Time:** store UTC. Business timezone defaults to Africa/Lagos. Each business has a `business_day_cutoff` setting that defines "today".

## A3. Invariants (each must have an automated test)

1. **Tenancy.** Every tenant row has `business_id NOT NULL`. Child tables use composite foreign keys `(business_id, parent_id)` so a row can never reference another tenant's record. The business is resolved from the authenticated user's membership and the `X-Business-Id` header, validated against that membership, never from a request body. Cross-tenant access returns **404**.
2. **Append-only ledger.** Posted journal entries and lines are immutable. Corrections are reversal entries. Every entry balances (total debits equal total credits) and records `source_type` and `source_id`.
3. **Idempotency.** Every write endpoint with financial or stock effect requires an `Idempotency-Key` header (UUID). A replay returns the original response. The same key with a different payload returns 409. Two simultaneous requests with the same key execute once.
4. **Branch dimension.** Every stock, sale and expense row carries `branch_id`. Each business gets a default branch at creation.
5. **Atomic commands.** Each financial command runs in one DB transaction. Lock stock rows in a fixed order (by id) to avoid deadlocks, and retry deadlocks up to 3 times.
6. **Negative stock is allowed** by default (`allow_negative_stock = true`) and flagged. Shops sell before records catch up, and offline devices can oversell.
7. **Costing.** Weighted-average cost per product per branch. Purchase transport and loading costs are allocated into inventory cost, by value by default.
8. **AI boundary.** AI code may only (a) call approved read-only query tools and (b) create `ai_action_proposals`. Only the `ConfirmProposal` action commits, and it re-validates everything. Proposals expire (default 15 minutes), confirm is idempotent, and user edits create a new revision. AI never runs SQL. Customer names, notes and OCR text are untrusted data and are never treated as instructions.
9. **Reports are computed by SQL.** The LLM may only phrase numbers supplied by the report service. A test checks that every number in generated text appears in the report input.
10. **Authorisation.** Token abilities plus policies on every model. Staff see only what their role allows.
11. **Audit.** Log authentication events, permission changes, financial commands, AI proposals and confirmations, and any super-admin access.
12. **Privacy.** Audio is deleted after transcription unless the user opts in. No personal data in logs.

## A4. Engineering conventions

- API under `/api/v1`, with the OpenAPI contract in `docs/openapi.yaml` updated in the same change as the endpoint.
- Error format: `{"error":{"code":"...","message":"...","details":{}}}`.
- i18n scaffold from day one (English only at first). Naira formatting through one helper.
- Initial JS bundle at most 300 KB gzipped. Must be usable on low-end Android over slow connections.
- No new dependency without a one-line justification in `docs/DECISIONS.md`.
- Never present a placeholder as a finished feature. Mark unfinished work clearly.
- Conventional commits on feature branches.

## A5. Definition of done and reporting

A phase is done only when it has backend, frontend integration, migrations, validation, permissions, tests, error handling, docs and a working end-to-end flow. At the end of each phase, stop and report:

1. Completed features.
2. Files created and modified.
3. Migrations and schema changes.
4. Test results (paste the real output).
5. Known limitations.
6. Step-by-step instructions to verify.

Then wait for approval. Do not start the next phase.

---

# Part B: Accounting Posting Rules

## Default chart of accounts (seeded per business)

| Code | Account | Type |
| --- | --- | --- |
| 1000 | Cash | Asset |
| 1010 | Bank | Asset |
| 1020 | POS Settlement | Asset |
| 1100 | Accounts Receivable | Asset |
| 1200 | Inventory | Asset |
| 2000 | Accounts Payable | Liability |
| 2100 | Customer Deposits | Liability |
| 3000 | Owner's Capital | Equity |
| 3100 | Owner's Drawings | Equity |
| 4000 | Sales Revenue | Income |
| 4100 | Sales Returns and Discounts | Contra-income |
| 5000 | Cost of Goods Sold | Expense |
| 5100 | Inventory Adjustments | Expense |
| 6000 to 6900 | Operating expenses (Transport, Rent, Salaries, Power, Airtime and Data, Other) | Expense |
| 6950 | Bad Debt | Expense |

## Posting rules

| Event | Debit | Credit |
| --- | --- | --- |
| Sale ₦45,000 at cost ₦36,000, ₦20,000 paid, ₦25,000 on credit | Cash 20,000; Accounts Receivable 25,000; COGS 36,000 | Sales Revenue 45,000; Inventory 36,000 |
| Customer payment ₦12,500 | Cash or Bank 12,500 | Accounts Receivable 12,500 |
| Overpayment (excess) | Cash or Bank | Customer Deposits |
| Discount given at sale | Sales Returns and Discounts | (reduces the amount received or owed) |
| Sale return, refunded | Sales Returns and Discounts; Inventory (at original cost) | Cash or Accounts Receivable; COGS (at original cost) |
| Purchase ₦100,000 plus ₦4,000 transport, goods on credit and transport paid in cash | Inventory 104,000 | Accounts Payable 100,000; Cash 4,000 |
| Supplier payment | Accounts Payable | Cash or Bank |
| Operating expense | Expense account | Cash or Bank |
| Owner withdrawal | Owner's Drawings | Cash or Bank |
| Capital contribution | Cash or Bank | Owner's Capital |
| Stock loss at current average cost | Inventory Adjustments | Inventory |
| Bad debt write-off | Bad Debt | Accounts Receivable |
| Reversal | Mirror of the original entry, linked by `reverses_entry_id` |  |
| Opening balances | Cash, Receivables, Inventory | Payables, Owner's Capital (balancing figure) |
| Branch transfer | Inventory (branch B) | Inventory (branch A), no profit effect |

## Definitions

- **Gross profit** = sales revenue minus discounts and returns minus COGS.
- **Net profit** = gross profit minus operating expenses, bad debt and stock adjustments.
- Purchases and owner withdrawals never affect profit.
- **Subledger rule:** customer and supplier ledger rows are posted by the same command as their journal lines. Total customer balances must equal the Accounts Receivable balance, and supplier balances must equal Accounts Payable. A scheduled reconciliation job and an automated test enforce this.

---

# Part C: Phase 0 Prompt (Voice and Extraction Spike)

Goal: find out whether speech-to-text plus structured extraction is accurate enough on real Nigerian English and Pidgin trader speech, **before** the voice product is designed. This is a standalone tool in `tools/voice-eval/`. It is not part of the app.

## Deliverables

1. **Corpus kit.** A recording protocol and a template for at least 200 utterances from at least 5 speakers.
   - Intents: sale, purchase, expense, customer payment, queries (debt, stock, daily sales).
   - Conditions: quiet room, busy shop, market noise.
   - Languages: Nigerian English and Pidgin.
   - Number styles: "five thousand", "5k", "two hundred and fifty", "half", "N45,000", mixed units.
   - Each clip has a ground-truth JSON: intent, items, quantity, unit, amount, `amount_type` (unit price or total), customer, payment status.
   - Include a speaker consent text. Audio is never committed to git.
2. **Speech harness.** A provider interface with at least two providers (OpenAI's current transcription model plus one alternative). For each clip, output the transcript, word error rate, number-token accuracy, latency and estimated cost.
3. **Extraction harness.** Transcript to JSON Schema structured output, compared with ground truth at field level. It must detect ambiguity, for example "5,000" with no hint whether it is per unit or the total.
4. **Dictionary experiment.** Run extraction with and without a per-business context (product names, customer aliases, usual prices) and compare.
5. **Report** with results by provider, language and noise level; latency P50 and P95; cost per utterance; failure analysis; and a go/no-go recommendation.

## Go/no-go thresholds (defaults, adjust before running)

| Metric | Target |
| --- | --- |
| Intent accuracy | 95% or higher |
| **Silent error rate**: amount or quantity wrong and not flagged for review | 3% or lower |
| Quantity correct | 92% or higher |
| Customer match, top result, with dictionary | 85% or higher |
| Median end-to-end latency (upload, speech, extraction) on 4G | 6 seconds or lower |

If the thresholds are missed, the report must propose a fallback: typing form as primary and voice as assistive, a narrower command grammar, or a different provider.

## Rules

No production app code. No audio or secrets in the repo. Delete recordings per the consent text after the study. Stop after the report and wait for approval.

---

# Part D: Phase 1 Prompt (Foundation and Ledger Core)

Follow `AGENTS.md` and `docs/accounting-rules.md` strictly.

## Defaults assumed (override before starting)

- **D1.** Login is phone-first (E.164, +234), with email optional. OTP by SMS comes later.
- **D2.** Roles and permissions use `spatie/laravel-permission` with teams enabled (team = business).
- **D3.** Weighted-average costing (used from Phase 3).
- **D4.** Money `DECIMAL(19,4)`, quantity `DECIMAL(18,4)`.
- **D5.** Sanctum personal access tokens for both web and, later, Android.
- **D6.** Pest for backend tests, Vitest for frontend.

## Scope

1. **Repository and tooling.** Monorepo with `backend/`, `frontend/` and `docs/`. Documented local setup. CI that runs Pest, Larastan, Pint, TypeScript checks, ESLint, Vitest and a bundle-size check.
2. **API conventions.** `/api/v1`, error envelope, pagination, request IDs, rate limiting.
3. **Authentication.** Register, login, logout, password reset, token revocation, device name per token. Email verification is optional in this phase.
4. **Tenancy.** Tables: `businesses`, `business_users`, `branches`, `business_settings`. Settings: currency NGN, timezone Africa/Lagos, `business_day_cutoff`, `allow_negative_stock`, `vat_enabled`. Provide a `BelongsToBusiness` trait with a global scope and a migration helper for composite foreign keys. Provide `BusinessContext` middleware and policies.
5. **Roles.** Owner, Administrator, Manager, Cashier, Storekeeper, Accountant, with a permission matrix defined in config and seeded.
6. **Onboarding.** API and UI: register, create a business (name, type: retail, service, job or hybrid), then automatically create the default branch, settings and chart of accounts (Part B). Include a business switcher.
7. **Ledger core (no UI).**
   - Tables: `accounts`, `journal_entries` (with `branch_id`, `entry_date`, `business_date`, `source_type`, `source_id`, `posted_by`, `reverses_entry_id`), `journal_lines` (debit and credit, party reference, `branch_id`).
   - Database checks: amounts are non-negative, and each line has exactly one of debit or credit.
   - `PostingEngine::post()` validates balance, tenant ownership of accounts and date rules.
   - `ReverseJournalEntry` action and a `TrialBalance` query service.
   - Posted rows cannot be updated or deleted. Enforce this in the model layer, and add optional database triggers for production.
8. **Idempotency middleware** and `idempotency_keys` table, per invariant 3.
9. **Audit log:** `audit_logs` table and an `Audit::record()` helper, wired to auth events, business creation, role changes and journal posting and reversal.
10. **Frontend shell.** Mobile-first layout, routing, auth screens, onboarding wizard, business switcher, typed API client generated from OpenAPI, i18n scaffold, error boundary, and a diacritics test page that renders `ỌJÀRA`, `Ọjà`, `Ẹ`, `À` with the chosen font.
11. **Docs.** `README.md` (run steps), `ARCHITECTURE.md` (tenancy, ledger, idempotency), `openapi.yaml`, and `DECISIONS.md`.

## Out of scope

Products, sales, customers, inventory, AI, offline queue, billing and Android. Do not start them.

## Acceptance criteria (each needs a passing test)

- **AC1.** A user in business A requesting a business B record by ID gets 404.
- **AC2.** A request with an `X-Business-Id` the user is not a member of gets 403 or 404 and creates no data.
- **AC3.** A child row referencing a parent from another business is rejected by the database.
- **AC4.** Creating a business creates exactly one default branch, the full chart of accounts and default settings, in one transaction.
- **AC5.** `PostingEngine` rejects an unbalanced entry and an entry using another tenant's account.
- **AC6.** Updating or deleting a posted journal entry or line fails.
- **AC7.** Reversing an entry makes the trial balance net to zero for that source, and the reversal links to the original.
- **AC8.** Trial balance totals debits equal credits after 1,000 randomly generated balanced entries.
- **AC9.** Same `Idempotency-Key` and payload replays the original response with no duplicate rows.
- **AC10.** Same key with a different payload returns 409.
- **AC11.** Two concurrent requests with one key create exactly one record.
- **AC12.** A Cashier token cannot call an Owner-only endpoint, and a Storekeeper cannot post a journal.
- **AC13.** Revoking a token makes the next request return 401.
- **AC14.** Login, failed login, business creation, role change and journal posting each write an audit row.
- **AC15.** The frontend registers, creates a business, switches business and logs out end to end, and the diacritics page renders correctly.
- **AC16.** CI is green, including Larastan, TypeScript strict and the bundle-size check.

When finished, produce the gate report from section A5 and stop for approval.

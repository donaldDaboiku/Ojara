# Requirements traceability

ỌJÀRA · requirement to phase to acceptance test · 29 November 2026

Status: Phase 0 has no recordings and no go/no-go. Phases 1 to 6 are in the repository. On 1 December 2026 the owner started Phase 7, Pilot B. No pilot businesses have been enrolled. There is no retention figure and no willingness-to-pay figure. Pilot A has not been run. Voice recording is not in the product.

## Foundation

| Requirement | Phase | Acceptance test |
| --- | --- | --- |
| Monorepo `backend/`, `frontend/`, `docs/`, `tools/` | 1 | CI checks out this layout |
| Laravel, PHP 8.3+, MySQL 8, Sanctum, Pest, Larastan, Pint | 1 | AC16 CI job |
| React, TypeScript strict, Vite, CSS Modules | 1 | AC16 typecheck and bundle budget |
| API `/api/v1`, error envelope, pagination, request id, rate limit | 1 | API convention feature test |
| Phone-first register and login, email optional, no SMS OTP | 1 | Auth feature test, AC13 |
| Logout, token device name, token revocation | 1 | AC13 |
| Password reset for accounts that have email | 1 | Password reset feature test. Phone-only limit is O2 |
| Business, membership, branch, settings | 1 | AC4 |
| Business context from membership and `X-Business-Id` | 1 | AC1, AC2 |
| Composite foreign keys | 1 | AC3 |
| Roles Owner, Administrator, Manager, Cashier, Storekeeper, Accountant | 1 | AC12 |
| Chart of accounts seeded per `docs/accounting-rules.md` | 1 | AC4 |
| `PostingEngine` balanced, tenant-safe entries | 1 | AC5, AC8 |
| Immutable posted journals and reversals | 1 | AC6, AC7 |
| Trial balance query | 1 | AC7, AC8 |
| Idempotency replay, mismatch 409, single concurrent execution | 1 | AC9, AC10, AC11 |
| Audit log on auth, business create, role change, post and reversal | 1 | AC14 |
| OpenAPI updated with endpoints | 1 | Contract file present in the Phase 1 change |
| Public landing page `/` | 1 | AC15 plus landing content test |
| Tenant admin page `/admin` | 1 | Admin authorisation feature test |
| Diacritics render ỌJÀRA, Ọjà, Ẹ, À | 1 | AC15 |
| i18n scaffold, English, one Naira helper | 1 | Unit test for the Naira helper |

## Commerce and stock

| Requirement | Phase | Acceptance test |
| --- | --- | --- |
| Products and units | 2 | Product feature test |
| Customers | 2 | Customer feature test |
| Cash sale, credit sale, partial payment | 2 | Sale posting test against the ₦45,000 example |
| Customer payment and overpayment to deposits | 2 | Payment posting test |
| Expenses, cashbook, opening balances, daily summary | 2 | Cashbook and opening-balance tests |
| Typing forms for every Phase 2 action | 2 | Frontend flow test |
| Customer subledger equals Accounts Receivable | 2 | Reconciliation test |
| Suppliers | 3 | Supplier feature test |
| Purchase with transport allocated into inventory | 3 | ₦100,000 plus ₦4,000 transport posting test |
| Weighted-average cost per product per branch | 3 | Costing test |
| Stock adjustment, stocktake, low-stock alert | 3 | Stock movement tests |
| Negative stock allowed and flagged, setting to disable | 3 behaviour, flag stored in 1 | Oversell flag test |
| Supplier subledger equals Accounts Payable | 3 | Reconciliation test |
| Receipts and invoices (PDF) | 3 | Document generation test |
| Profit, cash-flow and debt reports | 3 | Report tests. Purchases and drawings excluded from profit |
| Refunds and sale returns | 3 | Return posting test |
| Statements | 3 | Debt statement test |
| Quotations | 9 | Quotation test with jobs |

## Offline, AI, voice, platform

| Requirement | Phase | Acceptance test |
| --- | --- | --- |
| Voice corpus kit, consent, 200 utterances, 5 speakers, no audio in git | 0 | Protocol review. No fabricated scores |
| Two speech providers, extraction, dictionary on and off | 0 | Harness report with WER, field accuracy, latency, cost |
| Go/no-go thresholds | 0 | Report compares intent 95%, silent error 3%, quantity 92%, customer match 85%, median latency 6s |
| Dexie queue, sync, conflicts, visible status, manual retry | 4 | Offline matrix. Pending sales survive refresh |
| Duplicate offline sync does not double-post | 4 | Idempotency replay test |
| Text AI proposals, clarify, confirm, reject, expire at 15 minutes | 5 | Proposal tests. Confirm is the only commit path |
| AI cannot post without confirmation | 5 | Direct tool-commit test fails |
| Report narration uses only service numbers | 5 | Number-grounding test |
| AI quotas | 5 metering, 8 plan limits | Quota test |
| Voice recording, editable transcript, Pidgin and Nigerian English | 6 | Only if Phase 0 is go, or the documented fallback |
| Receipt OCR, barcode lookup | 6 | Fixture tests. OCR text treated as data |
| Pilot A, 5–10 businesses, typing only | 3 | Pilot notes, not an automated test |
| Pilot B, 20–30 businesses | 7 | Measurement report |
| Paystack, plans, renewals, grace, subscription admin | 8 | Payment verification test. Prices from config |
| Platform super-admin with audited access | 8 | Super-admin audit test |
| Jobs, appointments, advanced roles, extra branches, transfers, consolidated reports | 9 | Module tests. Transfer has no profit effect |
| Capacitor Android, push, WhatsApp reminders, backup and restore | 10 | Device and security review checklist |

## Invariants that apply in every later phase

| Invariant | Test origin |
| --- | --- |
| Cross-tenant access returns 404 | AC1, repeated for each new resource |
| Financial write requires idempotency key | AC9–AC11 |
| Journal stays balanced | AC5, AC8 |
| No float money | Money value-object test, static review of new posting code |
| AI does not commit | Phase 5 proposal tests |

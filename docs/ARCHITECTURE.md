# Architecture

ỌJÀRA · planning baseline · 29 November 2026

No application code exists yet. This is the shape Phase 1 will build, and the boundaries later phases must keep.

## Shape

```text
Browser
  /                 public landing page
  /register         phone-first registration
  /login
  /onboarding       create business
  /admin            tenant administration
  /app              later business modules (not Phase 1)

frontend/           React, TypeScript, Vite, CSS Modules
        |
        |  HTTPS JSON /api/v1
        |  Authorization: Bearer
        |  X-Business-Id
        |  Idempotency-Key on financial writes
        v
backend/            Laravel modular monolith
  app/Domain/Identity
  app/Domain/Tenancy
  app/Domain/Ledger
  app/Domain/Audit
  app/Http           thin controllers, form requests, API resources

MySQL 8             one database, business_id on every tenant row
```

Later domains (`Sales`, `Inventory`, `Purchasing`, `Ai`, `Billing`) are added in their phases. They call the ledger. They do not keep a second set of balances.

## Tenancy

A user authenticates with a Sanctum personal access token. The token carries a device name.

The active business is the `X-Business-Id` header. Middleware loads the membership and rejects an unknown or unauthorised business before the controller runs. A missing membership returns 404 for a resource route and 403 when the client is selecting a business context it does not belong to, matching acceptance tests AC1 and AC2.

Tenant models use `BelongsToBusiness`. The global scope always applies the current business. Queries do not accept `business_id` from the body.

Parent tables that are referenced by tenant children have a unique key `(business_id, id)`. Child foreign keys use that pair, so a journal line cannot point at another business's account.

## Ledger

`PostingEngine::post()` is the only way to insert a journal entry.

It checks:

- Debits equal credits, using decimal comparison.
- Every account belongs to the current business.
- Amounts are non-negative.
- Each line has exactly one of debit or credit.
- The entry has `source_type`, `source_id`, `branch_id`, `entry_date` and `business_date`.
- The whole insert runs in one transaction.

Posted `journal_entries` and `journal_lines` override update and delete to fail. Production may add triggers as a second lock. Phase 1 ships the model lock and a test. Triggers are optional and documented if they are added.

`ReverseJournalEntry` writes a new balanced entry with `reverses_entry_id` set. It does not edit the original.

`TrialBalance` is a read query. Phase 1 has no ledger UI.

Money is a value object over `brick/math`. JSON resources emit amount strings.

## Idempotency

Middleware on financial and stock routes requires `Idempotency-Key`. Phase 1 applies it to journal posting and reversal so the mechanism exists before sales.

The stored row holds the actor, business, key, request hash, status code and response body.

- Same key and same hash: return the stored response, write nothing.
- Same key and different hash: HTTP 409.
- Two concurrent requests: one transaction wins; the other reads the stored response. A unique index on `(business_id, user_id, idempotency_key)` plus a lock makes the second waiter.

## Audit

`Audit::record()` appends a row. Phase 1 wires registration and login success and failure, logout, business creation, role changes, and journal post and reversal. Audit rows are not updated.

## Authorisation

`spatie/laravel-permission` uses the business as the team id. Roles are seeded from a config matrix:

| Role | Phase 1 access |
| --- | --- |
| Owner | Full tenant admin, journal post and reversal |
| Administrator | Same as Owner except ownership transfer, which does not exist yet |
| Manager | Read business settings. No role changes. No manual journal post |
| Cashier | No `/admin` settings, no journal post |
| Storekeeper | No journal post |
| Accountant | Read audit and trial-balance endpoint. Journal post is Owner and Administrator only in Phase 1 |

AC12 requires a Cashier to fail an Owner-only route and a Storekeeper to fail journal posting. The matrix above is the rule those tests lock in.

## Web application

One Vite app. The landing page is server-independent marketing content plus links into auth. Copy is static and reviewed. It does not call the ledger.

After login, onboarding creates the business, default branch, settings and chart in one transaction (AC4). The business switcher lists memberships.

`/admin` reads and updates only the current business. Settings writes are not financial, so they do not require an idempotency key. Role changes write an audit row.

The font stack must render Ọ, À and Ẹ. A diacritics route in the app is the AC15 check. The landing page uses the same font.

The typed API client is generated from `docs/openapi.yaml` when the Phase 1 endpoints exist. English strings live in one catalog. Naira formatting goes through one helper.

The Phase 1 bundle budget is 300 KB gzipped for the initial JS. Recharts and Dexie stay out.

## API

Base path `/api/v1`.

Errors:

```json
{"error":{"code":"tenant_not_found","message":"Not found.","details":{}}}
```

List endpoints paginate. Every response includes a request id. Auth routes are rate limited.

Phase 1 endpoint list is in `docs/phases/PHASE_1_PLAN.md`. `docs/openapi.yaml` is created with those endpoints during implementation, not before the routes exist.

## Phase 0 tool

`tools/voice-eval/` is a separate small program. It does not import Laravel models and does not share the application database. Provider keys are local environment variables. Audio stays outside git. This tool is built and reported on before any `backend/` or `frontend/` work. Phase 1 starts after that gate is approved.

## What later phases must not break

- Sales, purchases and expenses post only through `PostingEngine`.
- Stock quantities and costs stay decimal.
- Offline sync replays with the same idempotency key the device used when the sale was captured.
- AI proposals call `PostingEngine` only from `ConfirmProposal` after a second validation.
- Reports that show money run SQL. The model receives those numbers and does not calculate new ones.

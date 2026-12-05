# Phase 1 plan — foundation, ledger, landing page and admin

Status: **in implementation.** The owner approved this plan on 29 November 2026 and on 30 November 2026 said to start the next phase. Phase 0 still has no voice go/no-go. Voice UI is not in this phase.

Phase 2 does not start at the end of this phase until a separate approval.

## Outcome

A local monorepo where a person can open the landing page, register with a phone number, create a retail, service, job or hybrid business, land on the tenant admin page, switch business, and log out. Creating a business writes one default branch, default settings and the full chart of accounts. The ledger can post and reverse a balanced entry. Tests AC1–AC16 pass for real.

## Implementation order

1. `git init` on this repository. No commit unless the owner asks.
2. Create Laravel in `backend/` on PHP 8.4 with MySQL 8, Sanctum, Pest, Pint and Larastan.
3. Add `spatie/laravel-permission` (teams) and `brick/math`. Record is already in `docs/DECISIONS.md`.
4. Create the Vite React TypeScript app in `frontend/` with CSS Modules, TanStack Query, Zustand, React Hook Form, Zod and Vitest. Do not add Tailwind, Dexie or Recharts.
5. Migrations and domain code, in this order: identity, tenancy, roles, ledger, idempotency, audit.
6. API routes and `docs/openapi.yaml` in the same change.
7. Landing page, auth screens, onboarding, business switcher, admin page, diacritics page.
8. CI workflow and the AC1–AC16 tests.
9. Gate report. Stop.

## Database

All tenant tables include `business_id` and a unique `(business_id, id)` where they are parents of composite foreign keys.

| Table | Purpose |
| --- | --- |
| `users` | `phone` unique E.164, `email` nullable unique, `name`, `password` |
| `personal_access_tokens` | Sanctum, with device name |
| `businesses` | `name`, `type` (`retail`, `service`, `job`, `hybrid`) |
| `business_user` | Membership |
| `branches` | One default branch at creation. `is_default` |
| `business_settings` | `currency` NGN, `timezone` Africa/Lagos, `business_day_cutoff`, `allow_negative_stock` true, `vat_enabled` false |
| `accounts` | Chart. Code unique per business |
| `journal_entries` | `branch_id`, `entry_date`, `business_date`, `source_type`, `source_id`, `posted_by`, `reverses_entry_id` |
| `journal_lines` | Non-negative amount, exactly one of debit or credit, account, optional party, `branch_id` |
| `idempotency_keys` | Unique `(business_id, user_id, idempotency_key)`, request hash, stored response |
| `audit_logs` | Append-only. `business_id` nullable for login events before a business exists |
| Spatie permission tables | Team foreign key is `business_id` |

Journal lines reference `(business_id, journal_entry_id)` and `(business_id, account_id)`. Entries reference `(business_id, branch_id)`.

Model-level guards reject update and delete of posted entries and lines. A database check enforces non-negative amounts and exactly one side of the line.

## API

Prefix `/api/v1`.

| Method | Path | Notes |
| --- | --- | --- |
| POST | `/auth/register` | Phone, password, name, optional email |
| POST | `/auth/login` | Phone and password. Device name |
| POST | `/auth/logout` | Revokes the current token |
| POST | `/auth/forgot-password` | Email path only. See O2 |
| POST | `/auth/reset-password` | Email token |
| GET | `/auth/tokens` | Current user's tokens |
| DELETE | `/auth/tokens/{id}` | Revoke |
| GET | `/businesses` | Memberships |
| POST | `/businesses` | Create business, branch, settings, chart. One transaction |
| GET | `/businesses/current` | Requires `X-Business-Id` |
| PATCH | `/businesses/current` | Owner, Administrator |
| GET | `/branches` | Current business |
| GET | `/settings` | Current business |
| PATCH | `/settings` | Owner, Administrator |
| GET | `/members` | |
| POST | `/members` | Owner, Administrator. Writes audit |
| PATCH | `/members/{id}` | Role change. Writes audit |
| GET | `/accounts` | Chart |
| POST | `/journal-entries` | Idempotency-Key. Owner, Administrator |
| POST | `/journal-entries/{id}/reversals` | Idempotency-Key |
| GET | `/reports/trial-balance` | Accountant, Owner, Administrator |
| GET | `/audit-logs` | Owner, Administrator, Accountant |

Cross-tenant resource reads return 404.

## Landing page

Route `/` in the React app.

- Header: ỌJÀRA and GITSYSTEMNG.
- Tagline: Your Business. Your Voice. Your Growth.
- Short plain-language sections for sales, stock, customers, debts and expenses.
- One sentence that voice is evaluated before it is offered, and that typing works without AI.
- Buttons: Create an account, Log in.
- Footer with GITSYSTEMNG.
- No prices, no fake quotes, no sample dashboards that look like live books.

## Admin page

Route `/admin`.

- Requires a token and a current business.
- Shows business name, type, default branch and the five settings.
- Owner and Administrator can edit profile and settings and can change member roles.
- Accountant can open audit and a link or view of trial balance.
- Manager can read settings.
- Cashier and Storekeeper are refused from role changes and from journal posting (AC12).
- Empty states say the books have no entries yet. They do not show invented totals.

## Frontend shell

- Mobile-first layout.
- Auth screens and a three-step onboarding wizard: account, business, confirmation.
- Business switcher in the admin header.
- Error boundary and the standard API error envelope.
- English catalog and one `formatNaira` helper.
- Diacritics page used by AC15.
- Generated API client from `docs/openapi.yaml`.

## Tests

Backend feature tests for AC1–AC14. AC8 posts 1,000 balanced random entries and asserts the trial balance. AC11 fires two concurrent requests. Frontend Vitest covers the Naira helper, landing copy presence, and the admin role gate at the router. AC15 is a browser pass of register, create business, switch business, log out, and the diacritics page. AC16 is CI: Pest, Larastan, Pint, `tsc`, ESLint, Vitest, and a gzip bundle check at 300 KB.

Failed tests stay failed. They are not skipped to make the gate look green.

## CI

GitHub Actions, or the host the owner prefers if this repository is not on GitHub. The workflow runs on push and pull request. It uses MySQL 8 as a service. PHP 8.3 or 8.4.

## Local verification the gate report will include

1. Copy `.env.example` to `backend/.env`. Set the Laragon MySQL password.
2. `composer install`, `php artisan migrate --seed`, `php artisan test`.
3. `npm install`, `npm run dev` in `frontend/`.
4. Open `/`, register, create a business, confirm the chart has every account in `docs/accounting-rules.md`, open `/admin`, switch business, log out.

## Explicitly not in Phase 1

Products, customers, sales, expenses, suppliers, purchases, stock, PDF invoices, offline queue, AI, voice UI, OCR, barcode, Paystack, super-admin, jobs, appointments, Android.

## Gate

When the work is finished, stop. The report follows section A5 of `AGENTS.md` and pastes the real test output. The next phase waits for the owner.

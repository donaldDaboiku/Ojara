# ỌJÀRA

AI-powered business management for Nigerian small businesses, by GITSYSTEMNG.

**Your Business. Your Voice. Your Growth.**

Phase 0 has a voice-evaluation tool in `tools/voice-eval/` and no scored recordings, so there is no go/no-go. Phase 1 is the foundation: the Laravel API, the React app, the ledger, the landing page and the tenant admin page. Phase 2 adds products, customers, sales, payments, expenses, opening balances and the shop books page at `/books`. Phase 3 adds suppliers, purchases, stock counts, returns, receipts and the stock page at `/stock`. Phase 4 keeps a sale, an expense or a purchase on the phone when the connection drops, then sends it once. Phase 5 adds a text assistant at `/assistant`. It can prepare a sale or an expense, and the books change only after confirmation. Phase 6 adds a barcode on a product and lets a pasted supplier receipt become a purchase proposal. A photo is not read, and there is no voice recording screen. Pilot A and Pilot B have not been run. A live model score has not been measured.

## Run locally

MySQL 8 needs two databases, `ojara` and `ojara_test`, both `utf8mb4_unicode_ci`. Put the Laragon root password in `backend/.env` only.

```text
cd backend
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
php artisan test

cd ../frontend
npm install
npm run dev
```

The API listens on `http://127.0.0.1:8000` (`php artisan serve`). The web app listens on `http://127.0.0.1:5173` and proxies `/api` to the API.

## Read first

| Document | Purpose |
| --- | --- |
| `AGENTS.md` | Permanent engineering rules |
| `docs/MASTER_SPECIFICATION.md` | Unified product requirements |
| `docs/DECISIONS.md` | Resolved conflicts and open approvals |
| `docs/ARCHITECTURE.md` | Tenancy, ledger, API and web shape |
| `docs/accounting-rules.md` | Posting rules |
| `docs/TRACEABILITY.md` | Requirement, phase and acceptance test |
| `docs/openapi.yaml` | Phase 1, Phase 2 and Phase 3 HTTP contract |
| `docs/phases/PHASE_0_PLAN.md` | Voice evaluation plan |
| `docs/phases/PHASE_0_STATUS.md` | Voice study is not complete |
| `docs/phases/PHASE_1_PLAN.md` | Foundation, landing page, admin page and ledger plan |

## Local environment observed

Checked on 29 November 2026.

| Tool | Found |
| --- | --- |
| PHP | 8.4.21 |
| Composer | 2.9.4 |
| Node.js | 25.5.0 |
| npm | 11.8.0 |
| MySQL client | 8.4.3 (Laragon) |
| Git | 2.47.1 |

## Repository layout

```text
backend/     Laravel API
frontend/    React, TypeScript, Vite
docs/        Specifications, architecture, phase reports
tools/       Standalone tools, including voice evaluation
```

## Source documents

The Build Pack is kept at `docs/source/build-pack.md`. Its operative parts are in `AGENTS.md` and `docs/accounting-rules.md`. The file named `Pasted text(5).txt` was not on disk. See `docs/DECISIONS.md` decision C1.

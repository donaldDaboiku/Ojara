# ỌJÀRA master specification

GITSYSTEMNG · Unified product requirements · 29 November 2026

This document merges the execution prompt and the Build Pack. Where they disagreed, `docs/DECISIONS.md` records the resolution. The separate product file `Pasted text(5).txt` was not available. Requirements below are only those stated in the execution prompt or the Build Pack.

## Product

| Item | Value |
| --- | --- |
| Name | ỌJÀRA |
| Technical identifier | `ojara` |
| Parent company | GITSYSTEMNG |
| Tagline | Your Business. Your Voice. Your Growth. |
| Category | AI-powered business management and operations platform |
| Market | Nigeria first, then global |
| Platforms | Web, PWA, then Android |
| Architecture | Laravel modular monolith, React TypeScript, MySQL |
| AI | Cloud-powered, provider-independent, keys on the server |

The name comes from the Yoruba root Ọjà, market. ỌJÀRA is the coined brand. Visible text keeps the diacritics. Packages, database names and URLs use `ojara`.

A business owner must be able to speak, type, or use a dashboard to manage sales, purchases, stock, customers, debts, expenses and performance. Conversational AI does not replace conventional forms. If AI is down, the books still work.

## Who it is for

Nigerian small businesses, retail first. Service, job-based and hybrid businesses are selected during onboarding and unlock the matching capabilities in later phases. Staff share one business with different permissions. One person may belong to more than one business.

## Public site and tenant admin

These two surfaces were added by the owner to the execution prompt.

### Landing page

Public, unauthenticated, route `/`.

- Shows ỌJÀRA, GITSYSTEMNG and the tagline with correct diacritics.
- Explains, in plain language, that the owner can record sales, purchases, stock, customers, debts and expenses by typing now, and by voice after the voice evaluation passes.
- Offers register and log in. No invented testimonials, customer counts or sample financial results.
- Does not hardcode subscription enforcement. Proposed prices stay out of the page until plans are configuration-driven in Phase 8.

### Admin page

Authenticated route `/admin`, for the Owner and Administrator roles of the current business.

Phase 1 includes:

- Business profile (name and type).
- Default branch.
- Settings: currency NGN, timezone Africa/Lagos, business-day cutoff, allow negative stock, VAT enabled flag.
- Members and roles from the Phase 1 permission matrix.
- Recent audit events for this business.

It does not include sales charts, stock, billing or platform super-administration. Those arrive in the phases in `docs/TRACEABILITY.md`. A Cashier, Storekeeper, Manager or Accountant who opens `/admin` sees only the sections their role allows. Platform super-admin remains Phase 8.

## Business capabilities

Each line is a real module on the shared ledger and tenant model. None of these are in the current repository yet.

| # | Capability | Phase |
| --- | --- | --- |
| 1 | AI business assistant | 5, voice in 6 |
| 2 | Sales management | 2 |
| 3 | Inventory management | 3 |
| 4 | Customer management | 2 |
| 5 | Customer credit and repayments | 2 |
| 6 | Supplier management | 3 |
| 7 | Purchase and procurement | 3 |
| 8 | Finance and cashbook | 2 |
| 9 | Double-entry accounting | 1 foundation, postings from 2 |
| 10 | Job and project management | 9 |
| 11 | Appointment management | 9 |
| 12 | Invoices and receipts | 3 |
| 13 | Quotations and statements | 3 for statements with debt reports; quotations with jobs in 9 |
| 14 | Business reports | 2 daily summary, 3 profit, cash-flow and debt |
| 15 | Staff and permissions | 1 core roles, 9 advanced roles |
| 16 | Branch management | 1 default branch, 9 extra branches and transfers |
| 17 | Notifications and automation | 10, with WhatsApp reminders |
| 18 | Subscription billing | 8 |
| 19 | Super-administrator management | 8 |
| 20 | Offline PWA | 4 |
| 21 | Voice commands | 0 evaluation, 6 product |
| 22 | OCR and barcode scanning | 6 |
| 23 | Android application | 10 |
| 24 | Public landing page | 1 |
| 25 | Tenant admin page | 1 |

Quotations are named in the execution prompt and are not given their own Build Pack phase. They are planned with Phase 9 jobs, because a quotation is a pre-job or pre-sale document and Phase 3 already covers invoices, receipts and debt statements. This split is recorded so the feature is not dropped.

## Accounting

The posting rules in `docs/accounting-rules.md` are mandatory.

- Genuine double-entry ledger.
- Posted entries and lines are immutable. Corrections are reversals.
- Every journal entry balances and links to its source.
- Customer and supplier subledgers reconcile to control accounts.
- Weighted-average cost per product per branch.
- Transport and loading on purchases go into inventory cost, by value unless the business setting says otherwise.
- Financial commands run in one database transaction.
- The AI assistant never posts. A person confirms a proposal, then a domain action re-validates and posts.

## Security and tenancy

- Shared-database multi-tenancy.
- `BelongsToBusiness` global scope and `BusinessContext` middleware.
- Policies on tenant models. Six seeded roles: Owner, Administrator, Manager, Cashier, Storekeeper, Accountant.
- Composite foreign keys on tenant relationships.
- Audit log for authentication, permission changes, financial commands, AI proposals and confirmations, and super-admin access.
- Idempotency on every write that changes money or stock.
- Rate limiting, request IDs, Sanctum tokens with a device name.
- Unauthorised cross-tenant access returns 404, not the other business's data.
- Customer names, notes, OCR text and uploaded documents are untrusted data.

## AI safety

The assistant may read through approved tools, extract fields, ask questions, create proposals and explain numbers that a report service already calculated. It may not run SQL, invent figures, or commit a financial action.

Proposal lifetime defaults to 15 minutes. Confirmation is idempotent. An edit creates a new revision.

## Voice

Full voice UI waits for Phase 0. Phase 0 is a standalone tool in `tools/voice-eval/`. It needs a consented corpus of at least 200 Nigerian English and Pidgin utterances from at least five speakers, two speech-to-text providers, and the thresholds in the Phase 0 plan. Recordings are not committed to git and are not invented.

Phase 1 starts only after the owner approves the Phase 0 gate report. The Build Pack allowed the two phases to run together. The owner reversed that on 29 November 2026.

## Offline

Phase 4 adds a PWA, service worker, IndexedDB via Dexie, an idempotent sync queue, conflict handling, a visible sync state and manual retry. Offline sales, expenses and purchases must not disappear. AI, OCR and WhatsApp show that they need a connection. Negative stock is allowed by default and flagged. A business can turn that off.

## Commercial

Proposed monthly prices are planning assumptions only: Free ₦0, Starter ₦2,500, Professional ₦5,000, Business ₦10,000, Enterprise custom. Phase 8 stores plans as data. Paystack verification, renewals, grace periods and AI quotas are Phase 8.

Hosting is local until the application works. Namecheap shared hosting is evaluated before any production deploy, against PHP, MySQL, Composer, SSH, cron, queues, storage and memory. If shared hosting cannot run queues, the recommendation will be a VPS. The application is not designed around an unverified host.

## Development sequence

Work stops at the end of each phase for a gate report and the owner's approval.

| Phase | Name |
| --- | --- |
| 0 | Voice and extraction evaluation. Must finish before Phase 1 |
| 1 | Foundation, ledger core, landing page, tenant admin. Starts after the Phase 0 gate is approved |
| 2 | Core commerce |
| 3 | Purchases, stock, documents, profit and debt reports, then Pilot A |
| 4 | Offline PWA |
| 5 | Text AI assistant |
| 6 | Voice, OCR and barcode, only if Phase 0 supports it |
| 7 | Pilot B |
| 8 | Subscriptions and platform administration |
| 9 | Jobs, appointments, advanced roles, branches, transfers |
| 10 | Android and public launch |

## Out of scope until the matching phase

Products, sales, customers, inventory, offline queue, billing, Android, voice product UI, OCR, barcode, jobs, appointments and platform super-admin are not part of the first implementation pass.

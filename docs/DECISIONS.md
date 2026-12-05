# Architectural decisions

ỌJÀRA · GITSYSTEMNG · 29 November 2026

Approved product decisions are not reopened here. This file records how conflicts were resolved and which defaults were adopted. The owner approved the Phase 0 plan, the sequence, and items O1–O5 on 29 November 2026.

On 30 November 2026 the owner said to start the next phase while the voice study still has no recordings. Phase 1 foundation code started on that instruction. Later the same day the owner said to start the next phase again, and Phase 2 commerce coding started. After that gate, the owner said to start the next phase once more, and Phase 3 stock coding started. The owner then accepted that work and Phase 4 offline coding started. On 30 November 2026 the owner approved Phase 4 and Phase 5 text-assistant coding started. On 1 December 2026 the owner said to start Phase 6. Later the same day the owner said to start Phase 7. Phase 0 is still not a go. Voice recording stays closed. Pilot A and Pilot B have not been run. Typing, barcodes, and pasted receipt lines are the path that is built.

## Approved and closed

| ID | Decision |
| --- | --- |
| D-NAME | User-facing name ỌJÀRA. Technical identifier `ojara`. Parent company GITSYSTEMNG. Tagline: Your Business. Your Voice. Your Growth. Never use TalkBiz. |
| D-STACK | Laravel modular monolith, React + TypeScript, MySQL 8, Sanctum, queues, local-first development. |
| D-MARKET | Nigeria first. Voice direction is Nigerian English and Pidgin. Business models: retail, service, job-based and hybrid, with retail-first onboarding. |
| D-MONEY | `DECIMAL(19,4)` money, `DECIMAL(18,4)` quantity, Money value object, string money in JSON, no floating-point money. |
| D-LEDGER | Double-entry, immutable posted entries, reversals, weighted-average costing, confirmation before any AI financial post. |
| D-TENANT | Shared database. `business_id` on every tenant row. Business comes from membership plus a validated `X-Business-Id` header. Cross-tenant reads return 404. |
| D-AUTH | Phone-first (E.164, +234). Email optional. SMS OTP is not required until its integration phase. |
| D-AI | Cloud AI behind backend interfaces. Credentials never ship to the frontend or Android build. |
| D-PRICE | Proposed plans (Free ₦0, Starter ₦2,500, Professional ₦5,000, Business ₦10,000, Enterprise custom) are planning assumptions. Limits and prices stay configurable. No marketing automation. |

## Sequence

| ID | Decision |
| --- | --- |
| D-SEQ-1 | Phase 1 starts only after Phase 0 is complete. The owner set this on 29 November 2026. The Build Pack line that Phase 0 "runs beside Phase 1" is overridden. Phase 0 is complete when the gate report has a factual go/no-go from real recordings, or a fallback the owner accepts. The source pack in `docs/source/build-pack.md` is unchanged so the original wording stays visible. |
| D-SEQ-2 | On 30 November 2026 the owner started Phase 1 before a voice go/no-go. The study is still incomplete. The fallback in use is typing. Voice screens are not part of Phase 1. |
| D-SEQ-3 | Later on 30 November 2026 the owner said to start the next phase again. Phase 2 is products, customers, sales, payments, expenses, opening balances and the cashbook. A sale copies the product cost onto the line until a purchase has set a branch average. |
| D-SEQ-4 | Later on 30 November 2026 the owner said to start the next phase again. Phase 3 is suppliers, purchases with transport in the inventory cost, weighted-average cost, stock counts, returns, receipts and the profit and debt reports. Pilot A has not been run. |
| D-SEQ-5 | On 30 November 2026 the owner accepted the Phase 3 result and said to start the next phase. Phase 4 keeps sales, expenses and purchases on the phone until they can be sent. The same idempotency key is used on every attempt. |
| D-SEQ-6 | On 30 November 2026 the owner approved the Phase 4 result and said to start Phase 5. The text assistant may read reports and create proposals. Only ConfirmProposal posts, after checking the proposal again. Proposals expire after 15 minutes. A live model score is not claimed: the checked reader is the rule extractor and the golden set in `backend/tests/Fixtures/assistant-golden.json`. |
| D-SEQ-7 | On 1 December 2026 the owner said to start Phase 6. A product can carry a barcode, and the same code in another business stays hidden. Pasted receipt lines can become a purchase proposal. Confirm is still the only post. A photo is refused with `receipt_photo_unavailable`. Speech-to-text is not connected, because Phase 0 has no go. |
| D-SEQ-8 | On 1 December 2026 the owner said to start Phase 7. Phase 7 is Pilot B. It needs 20 to 30 real businesses and a measurement of who keeps using the shop books and what they would pay. No shops were enrolled by this change. No retention figure and no willingness-to-pay figure exist. Phase 8 waits for a real Pilot B report, or for the owner to accept that the pilot has not been run and to say to start the next phase. |

## Conflicts resolved

### C1. Missing product specification file

`Pasted text(5).txt` was named as the comprehensive product specification and was not in the repository, Desktop, Documents or Downloads on 29 November 2026. The Build Pack was found at `C:\Users\Donald-IT\Downloads\ỌJÀRA Build Pack Project Rules and Phase Prompts.md`.

`docs/MASTER_SPECIFICATION.md` is unified from the execution prompt and the Build Pack. If the missing file contains requirements that are not in those two sources, drop it into `docs/source/` before Phase 1 implementation so the matrix can be extended. Nothing from that file was invented to fill the gap.

### C2. AI provider

The Build Pack names OpenAI as the AI implementation. The execution prompt requires provider-independent cloud AI and a comparison of at least two speech-to-text providers.

**Resolution:** interfaces are provider-independent. OpenAI is the first adapter, not the only one. Model names stay in environment configuration. The second speech provider is Google Cloud Speech-to-Text (O1, approved).

### C3. Landing page

The execution prompt says the task is not a request to build only a landing page. The owner then added a landing page and an admin page to this prompt.

**Resolution:** both are in scope, inside the real application, not instead of it. See D-WEB-1.

### C4. Operating expense account codes

The Build Pack lists operating expenses as the range 6000 to 6900 without assigning each name a code. Phase 1 must seed concrete codes.

**Resolution:** 6000 Transport, 6100 Rent, 6200 Salaries, 6300 Power, 6400 Airtime and Data, 6900 Other, 6950 Bad Debt. Recorded in `docs/accounting-rules.md`.

### C5. Super-admin versus tenant admin

Phase 8 owns platform super-administration, Paystack and subscription management. The owner asked for an admin page together with the landing page.

**Resolution:** the Phase 1 admin page is the tenant administration screen for Owner and Administrator. Platform super-admin stays in Phase 8. The owner approved this (O3).

## Adopted defaults

| ID | Choice | Why |
| --- | --- | --- |
| D-RBAC-1 | `spatie/laravel-permission` with teams. The team is the business. | Build Pack default D2. Avoids a second permission system. Teams map cleanly onto `business_id`. |
| D-MONEY-1 | `brick/math` plus a small Money value object in `app/Domain/Ledger`. | Decimal arithmetic without pulling a full currency library before multi-currency exists. Currency is NGN in Phase 1. |
| D-FE-1 | CSS Modules. Tailwind is not a dependency. | Build Pack. Keeps the initial bundle under 300 KB gzipped. |
| D-TEST-1 | Pest for the API. Vitest for the frontend. | Build Pack default D6. |
| D-WEB-1 | One React app. `/` is the public landing page. `/admin` is the tenant admin page after login. API stays under `/api/v1`. | Owner addition. One codebase, no separate marketing site. |
| D-IDEM-1 | Idempotency keys are unique per `(business_id, user_id, key)`. | Stops one tenant's key from colliding with another's, and keeps replay scoped to the actor who created it. |
| D-EXPENSE-CODES | Seeded operating-expense codes in C4. | Phase 1 needs a deterministic chart for AC4. |

## Approved on 29 November 2026

| ID | Decision |
| --- | --- |
| O1 | The second Phase 0 speech provider is Google Cloud Speech-to-Text. |
| O2 | Phase 1 password reset sends an email link only when the account has an email. Phone-only accounts are told that reset arrives with SMS OTP later. Registration still requires a password. |
| O3 | `/admin` is tenant administration for the current business. Platform super-admin remains Phase 8. |
| O4 | Local MySQL is the installed Laragon 8.4 instance. Credentials stay in `backend/.env` and are never committed. |
| O5 | Audio is collected only with the consent text in `tools/voice-eval/consent.md`. Delete audio within 30 days of the go/no-go report. A transcript may be kept only when it contains no names the speaker did not approve. |

## Dependency justifications

| Package | Justification |
| --- | --- |
| `spatie/laravel-permission` | Team-scoped roles for six business roles without a custom RBAC schema. |
| `brick/math` | Exact decimal money and quantity math. |
| `laravel/sanctum` | Personal access tokens for web now and Android later. |
| TanStack Query, Zustand, React Hook Form, Zod | Server cache, UI state, and typed forms. Specified by the Build Pack. |
| `react-router-dom` | Client routes for the landing page, auth, onboarding, admin and diacritics page. |
| Dexie | The phone's local store for sales, expenses and purchases that have not been sent yet. |
| `fake-indexeddb` | Lets the offline queue tests open a real IndexedDB stand-in. Dev dependency only. |
| Recharts | Not installed until a phase that renders charts. |
| `laravel/pao` | Removed. It conflicts with Pest on Laravel 13. Pest is the test runner this phase requires. |
| PHPUnit | Pinned at 12.5.33 because Pest 4.7 does not allow a newer PHPUnit. |

No other dependencies are approved.

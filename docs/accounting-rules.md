# Accounting posting rules

GITSYSTEMNG · Permanent financial reference for ỌJÀRA

Money uses `DECIMAL(19,4)`. Quantities use `DECIMAL(18,4)`. Calculations use a decimal library. Posted journal entries and lines are immutable. Corrections are reversals. Every entry balances. Every entry links to its source record. Purchases and owner withdrawals are not operating expenses. Cash received is not revenue. Sales revenue is not profit.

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
| 6000 | Transport | Expense |
| 6100 | Rent | Expense |
| 6200 | Salaries | Expense |
| 6300 | Power | Expense |
| 6400 | Airtime and Data | Expense |
| 6900 | Other operating expense | Expense |
| 6950 | Bad Debt | Expense |

Codes 6000 to 6900 are operating expenses. The rows above are the seeded set. Further operating-expense accounts may be added later without reusing these codes.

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
- Inventory costing is weighted average per product per branch. Direct procurement costs such as transport and loading are allocated into inventory cost. The default allocation method is by value.
- Customer and supplier subledgers are not built until Phases 2 and 3. The chart, posting engine and these rules are seeded in Phase 1 so later modules post through one ledger.

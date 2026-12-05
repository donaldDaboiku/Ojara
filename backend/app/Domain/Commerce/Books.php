<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Ledger\Money;
use App\Domain\Tenancy\BusinessContext;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class Books
{
    /**
     * @return array{date: string, accounts: list<array{code: string, name: string, debit: string, credit: string}>}
     */
    public function cashbook(string $date): array
    {
        $rows = DB::table('journal_lines')
            ->join('journal_entries', function ($join): void {
                $join->on('journal_entries.id', '=', 'journal_lines.journal_entry_id')
                    ->on('journal_entries.business_id', '=', 'journal_lines.business_id');
            })
            ->join('accounts', function ($join): void {
                $join->on('accounts.id', '=', 'journal_lines.account_id')
                    ->on('accounts.business_id', '=', 'journal_lines.business_id');
            })
            ->where('journal_lines.business_id', $this->businessId())
            ->where('journal_entries.business_date', $date)
            ->whereIn('accounts.code', ['1000', '1010', '1020'])
            ->groupBy('accounts.code', 'accounts.name')
            ->orderBy('accounts.code')
            ->selectRaw('accounts.code as code, accounts.name as name, SUM(journal_lines.debit) as debit, SUM(journal_lines.credit) as credit')
            ->get();

        $accounts = [];
        foreach ($rows as $row) {
            $accounts[] = [
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'debit' => Money::format((string) $row->debit),
                'credit' => Money::format((string) $row->credit),
            ];
        }

        return ['date' => $date, 'accounts' => $accounts];
    }

    /**
     * @return array{date: string, sales: string, cash_sales: string, credit_sales: string, expenses: string}
     */
    public function daily(string $date): array
    {
        $businessId = $this->businessId();
        $sales = DB::table('sales')
            ->where('business_id', $businessId)
            ->where('entry_date', $date)
            ->selectRaw('COALESCE(SUM(total), 0) as total, COALESCE(SUM(paid), 0) as paid')
            ->first();
        $expenses = DB::table('expenses')
            ->where('business_id', $businessId)
            ->where('entry_date', $date)
            ->selectRaw('COALESCE(SUM(amount), 0) as total')
            ->value('total');

        $total = BigDecimal::of((string) ($sales->total ?? '0'));
        $paid = BigDecimal::of((string) ($sales->paid ?? '0'));

        return [
            'date' => $date,
            'sales' => Money::format(Amounts::text($total)),
            'cash_sales' => Money::format(Amounts::text($paid)),
            'credit_sales' => Money::format(Amounts::text($total->minus($paid))),
            'expenses' => Money::format((string) ($expenses ?? '0')),
        ];
    }

    /**
     * @return array{control: string, subledger: string, customers: list<array{id: int, name: string, balance: string}>}
     */
    public function receivables(): array
    {
        $businessId = $this->businessId();
        $rows = DB::table('customer_ledger_entries')
            ->join('customers', function ($join): void {
                $join->on('customers.id', '=', 'customer_ledger_entries.customer_id')
                    ->on('customers.business_id', '=', 'customer_ledger_entries.business_id');
            })
            ->where('customer_ledger_entries.business_id', $businessId)
            ->groupBy('customers.id', 'customers.name')
            ->orderBy('customers.name')
            ->selectRaw('customers.id as id, customers.name as name, SUM(customer_ledger_entries.debit) - SUM(customer_ledger_entries.credit) as balance')
            ->get();

        $customers = [];
        $subledger = BigDecimal::zero();
        foreach ($rows as $row) {
            $balance = Money::format((string) $row->balance);
            $subledger = $subledger->plus($balance);
            $customers[] = [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'balance' => $balance,
            ];
        }

        $control = DB::table('journal_lines')
            ->join('accounts', function ($join): void {
                $join->on('accounts.id', '=', 'journal_lines.account_id')
                    ->on('accounts.business_id', '=', 'journal_lines.business_id');
            })
            ->where('journal_lines.business_id', $businessId)
            ->where('accounts.code', '1100')
            ->selectRaw('COALESCE(SUM(journal_lines.debit) - SUM(journal_lines.credit), 0) as balance')
            ->value('balance');

        return [
            'control' => Money::format((string) ($control ?? '0')),
            'customers' => $customers,
            'subledger' => Money::format(Amounts::text($subledger)),
        ];
    }

    /**
     * @return array{control: string, subledger: string, suppliers: list<array{id: int, name: string, balance: string}>}
     */
    public function payables(): array
    {
        $businessId = $this->businessId();
        $rows = DB::table('supplier_ledger_entries')
            ->join('suppliers', function ($join): void {
                $join->on('suppliers.id', '=', 'supplier_ledger_entries.supplier_id')
                    ->on('suppliers.business_id', '=', 'supplier_ledger_entries.business_id');
            })
            ->where('supplier_ledger_entries.business_id', $businessId)
            ->groupBy('suppliers.id', 'suppliers.name')
            ->orderBy('suppliers.name')
            ->selectRaw('suppliers.id as id, suppliers.name as name, SUM(supplier_ledger_entries.credit) - SUM(supplier_ledger_entries.debit) as balance')
            ->get();

        $suppliers = [];
        $subledger = BigDecimal::zero();
        foreach ($rows as $row) {
            $balance = Money::format((string) $row->balance);
            $subledger = $subledger->plus($balance);
            $suppliers[] = ['id' => (int) $row->id, 'name' => (string) $row->name, 'balance' => $balance];
        }

        $control = DB::table('journal_lines')
            ->join('accounts', function ($join): void {
                $join->on('accounts.id', '=', 'journal_lines.account_id')
                    ->on('accounts.business_id', '=', 'journal_lines.business_id');
            })
            ->where('journal_lines.business_id', $businessId)
            ->where('accounts.code', '2000')
            ->selectRaw('COALESCE(SUM(journal_lines.credit) - SUM(journal_lines.debit), 0) as balance')
            ->value('balance');

        return [
            'control' => Money::format((string) ($control ?? '0')),
            'subledger' => Money::format(Amounts::text($subledger)),
            'suppliers' => $suppliers,
        ];
    }

    /**
     * @return array{sales: string, returns: string, cost: string, expenses: string, gross_profit: string, net_profit: string}
     */
    public function profit(): array
    {
        $moved = $this->movements();
        $net = fn (string $code, bool $creditMinusDebit): BigDecimal => $this->side($moved, $code, $creditMinusDebit);

        $sales = $net('4000', true);
        $returns = $net('4100', false);
        $cost = $net('5000', false);
        $expenses = BigDecimal::zero();
        foreach ($moved as $code => $pair) {
            if (str_starts_with((string) $code, '6') || (string) $code === '5100') {
                $expenses = $expenses->plus($pair['debit']->minus($pair['credit']));
            }
        }
        $gross = $sales->minus($returns)->minus($cost);

        return [
            'sales' => Money::format(Amounts::text($sales)),
            'returns' => Money::format(Amounts::text($returns)),
            'cost' => Money::format(Amounts::text($cost)),
            'expenses' => Money::format(Amounts::text($expenses)),
            'gross_profit' => Money::format(Amounts::text($gross)),
            'net_profit' => Money::format(Amounts::text($gross->minus($expenses))),
        ];
    }

    /**
     * @return array{inflow: string, outflow: string}
     */
    public function cashFlow(string $from, string $to): array
    {
        $rows = DB::table('journal_lines')
            ->join('journal_entries', function ($join): void {
                $join->on('journal_entries.id', '=', 'journal_lines.journal_entry_id')
                    ->on('journal_entries.business_id', '=', 'journal_lines.business_id');
            })
            ->join('accounts', function ($join): void {
                $join->on('accounts.id', '=', 'journal_lines.account_id')
                    ->on('accounts.business_id', '=', 'journal_lines.business_id');
            })
            ->where('journal_lines.business_id', $this->businessId())
            ->whereBetween('journal_entries.business_date', [$from, $to])
            ->whereIn('accounts.code', ['1000', '1010', '1020'])
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as debit, COALESCE(SUM(journal_lines.credit), 0) as credit')
            ->first();

        return [
            'inflow' => Money::format((string) ($rows->debit ?? '0')),
            'outflow' => Money::format((string) ($rows->credit ?? '0')),
        ];
    }

    /**
     * @return list<array{id: int, name: string, quantity: string, reorder_level: string}>
     */
    public function lowStock(int $branchId): array
    {
        $rows = DB::table('products')
            ->leftJoin('stock_balances', function ($join) use ($branchId): void {
                $join->on('stock_balances.product_id', '=', 'products.id')
                    ->on('stock_balances.business_id', '=', 'products.business_id')
                    ->where('stock_balances.branch_id', '=', $branchId);
            })
            ->where('products.business_id', $this->businessId())
            ->whereNotNull('products.reorder_level')
            ->whereRaw('COALESCE(stock_balances.quantity, 0) <= products.reorder_level')
            ->orderBy('products.name')
            ->get(['products.id', 'products.name', 'products.reorder_level', 'stock_balances.quantity']);

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'quantity' => Money::format((string) ($row->quantity ?? '0')),
                'reorder_level' => Money::format((string) $row->reorder_level),
            ];
        }

        return $items;
    }

    /**
     * @return array<string, array{debit: BigDecimal, credit: BigDecimal}>
     */
    private function movements(): array
    {
        $rows = DB::table('journal_lines')
            ->join('accounts', function ($join): void {
                $join->on('accounts.id', '=', 'journal_lines.account_id')
                    ->on('accounts.business_id', '=', 'journal_lines.business_id');
            })
            ->where('journal_lines.business_id', $this->businessId())
            ->groupBy('accounts.code')
            ->selectRaw('accounts.code as code, SUM(journal_lines.debit) as debit, SUM(journal_lines.credit) as credit')
            ->get();

        $moved = [];
        foreach ($rows as $row) {
            $moved[(string) $row->code] = [
                'debit' => BigDecimal::of((string) $row->debit),
                'credit' => BigDecimal::of((string) $row->credit),
            ];
        }

        return $moved;
    }

    /**
     * @param  array<string, array{debit: BigDecimal, credit: BigDecimal}>  $moved
     */
    private function side(array $moved, string $code, bool $creditMinusDebit): BigDecimal
    {
        $pair = $moved[$code] ?? ['debit' => BigDecimal::zero(), 'credit' => BigDecimal::zero()];

        return $creditMinusDebit ? $pair['credit']->minus($pair['debit']) : $pair['debit']->minus($pair['credit']);
    }

    private function businessId(): int
    {
        return (int) app(BusinessContext::class)->id;
    }
}

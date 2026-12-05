<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use App\Domain\Tenancy\BusinessContext;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class TrialBalance
{
    /**
     * @return array{debit: string, credit: string, accounts: list<array{code: string, name: string, debit: string, credit: string}>}
     */
    public function report(): array
    {
        $businessId = app(BusinessContext::class)->id;
        $query = DB::table('journal_lines')
            ->join('accounts', function ($join): void {
                $join->on('accounts.id', '=', 'journal_lines.account_id')
                    ->on('accounts.business_id', '=', 'journal_lines.business_id');
            });

        if ($businessId !== null) {
            $query->where('journal_lines.business_id', $businessId);
        }

        $rows = $query
            ->groupBy('accounts.code', 'accounts.name')
            ->orderBy('accounts.code')
            ->selectRaw('accounts.code as code, accounts.name as name, SUM(journal_lines.debit) as debit, SUM(journal_lines.credit) as credit')
            ->get();

        $debit = BigDecimal::zero();
        $credit = BigDecimal::zero();
        $accounts = [];

        foreach ($rows as $row) {
            $rowDebit = Money::format((string) $row->debit);
            $rowCredit = Money::format((string) $row->credit);
            $debit = $debit->plus($rowDebit);
            $credit = $credit->plus($rowCredit);
            $accounts[] = [
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'debit' => $rowDebit,
                'credit' => $rowCredit,
            ];
        }

        return [
            'debit' => $debit->toScale(4)->__toString(),
            'credit' => $credit->toScale(4)->__toString(),
            'accounts' => $accounts,
        ];
    }
}

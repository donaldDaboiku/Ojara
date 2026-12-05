<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Commerce\Models\Expense;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\PostingEngine;
use App\Domain\Tenancy\Models\Branch;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RecordExpense
{
    public function __construct(private readonly PostingEngine $engine) {}

    /**
     * @param  array{branch_id: int, account_id: int, entry_date: string, amount: string, tender: string, memo?: string|null}  $data
     */
    public function handle(User $user, int $businessId, array $data): Expense
    {
        return DB::transaction(function () use ($user, $businessId, $data): Expense {
            if (! Branch::query()->where('business_id', $businessId)->whereKey($data['branch_id'])->exists()) {
                throw new ApiException('branch_not_found', 'The branch is not in this business.', 422);
            }

            $account = Account::query()->where('business_id', $businessId)->find($data['account_id']);
            if (! $account instanceof Account || ! str_starts_with((string) $account->code, '6')) {
                throw new ApiException('expense_account_required', 'Choose an operating expense account.', 422);
            }

            $amount = Amounts::parse((string) $data['amount']);
            if (! $amount->isPositive()) {
                throw new ApiException('invalid_amount', 'The expense must be greater than zero.', 422);
            }

            $expense = Expense::query()->create([
                'business_id' => $businessId,
                'branch_id' => $data['branch_id'],
                'account_id' => $account->id,
                'entry_date' => $data['entry_date'],
                'amount' => Amounts::text($amount),
                'tender' => $data['tender'],
                'memo' => $data['memo'] ?? null,
            ]);

            $entry = $this->engine->post($businessId, $user, (int) $data['branch_id'], $data['entry_date'], [
                ['account_id' => $account->id, 'debit' => Amounts::text($amount), 'credit' => '0.0000'],
                ['account_id' => Amounts::account($businessId, Amounts::tender($data['tender'])), 'debit' => '0.0000', 'credit' => Amounts::text($amount)],
            ], $data['memo'] ?? 'Expense', 'expense', (string) $expense->id, 'expense_posted');

            $expense->update(['journal_entry_id' => $entry->id]);

            return $expense->refresh();
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use App\Domain\Audit\Audit;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Tenancy\Models\Branch;
use App\Exceptions\ApiException;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PostingEngine
{
    /**
     * @param  list<array{account_id: int, debit: string, credit: string}>  $lines
     */
    public function post(int $businessId, User $user, int $branchId, string $entryDate, array $lines, ?string $memo = null, string $sourceType = 'manual', ?string $sourceId = null, string $auditAction = 'journal_posted'): JournalEntry
    {
        return $this->write($businessId, $user, $branchId, $entryDate, $sourceType, $sourceId ?? (string) Str::uuid(), null, $lines, $memo, $auditAction);
    }

    public function reverse(JournalEntry $entry, User $user): JournalEntry
    {
        $entry->load('lines');
        $lines = $entry->lines->map(fn (JournalLine $line): array => [
            'account_id' => $line->account_id,
            'debit' => Money::format((string) $line->credit),
            'credit' => Money::format((string) $line->debit),
        ])->all();

        return $this->write(
            (int) $entry->business_id,
            $user,
            (int) $entry->branch_id,
            $entry->entry_date->toDateString(),
            'reversal',
            (string) $entry->id,
            (int) $entry->id,
            $lines,
            'Reversal of entry '.$entry->id,
            'journal_reversed',
        );
    }

    /**
     * @param  list<array{account_id: int, debit: string, credit: string}>  $lines
     */
    private function write(int $businessId, User $user, int $branchId, string $entryDate, string $sourceType, string $sourceId, ?int $reversesEntryId, array $lines, ?string $memo, string $auditAction): JournalEntry
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                return DB::transaction(function () use ($businessId, $user, $branchId, $entryDate, $sourceType, $sourceId, $reversesEntryId, $lines, $memo, $auditAction): JournalEntry {
                    return $this->insert($businessId, $user, $branchId, $entryDate, $sourceType, $sourceId, $reversesEntryId, $lines, $memo, $auditAction);
                });
            } catch (QueryException $exception) {
                if ($attempt === 3 || ! str_contains($exception->getMessage(), 'Deadlock')) {
                    throw $exception;
                }
            }
        }

        throw new ApiException('posting_failed', 'The journal entry could not be posted.', 500);
    }

    /**
     * @param  list<array{account_id: int, debit: string, credit: string}>  $lines
     */
    private function insert(int $businessId, User $user, int $branchId, string $entryDate, string $sourceType, string $sourceId, ?int $reversesEntryId, array $lines, ?string $memo, string $auditAction): JournalEntry
    {
        if ($lines === []) {
            throw new ApiException('unbalanced_entry', 'The journal entry does not balance.', 422);
        }

        $branch = Branch::query()->where('business_id', $businessId)->find($branchId);
        if (! $branch) {
            throw new ApiException('branch_not_found', 'The branch is not in this business.', 422);
        }

        $debit = BigDecimal::zero();
        $credit = BigDecimal::zero();
        $prepared = [];

        foreach ($lines as $line) {
            $lineDebit = Money::of($line['debit']);
            $lineCredit = Money::of($line['credit']);
            $debitPositive = $lineDebit->value()->isPositive();
            $creditPositive = $lineCredit->value()->isPositive();

            if ($debitPositive === $creditPositive) {
                throw new ApiException('invalid_line', 'Each line needs exactly one of debit or credit.', 422);
            }

            $account = Account::query()->where('business_id', $businessId)->find($line['account_id']);
            if (! $account) {
                throw new ApiException('account_not_found', 'One of the accounts is not in this business.', 422);
            }

            $debit = $debit->plus($lineDebit->value());
            $credit = $credit->plus($lineCredit->value());
            $prepared[] = [$account->id, (string) $lineDebit, (string) $lineCredit];
        }

        if (! $debit->isEqualTo($credit)) {
            throw new ApiException('unbalanced_entry', 'The journal entry does not balance.', 422);
        }

        $entry = JournalEntry::query()->create([
            'business_id' => $businessId,
            'branch_id' => $branch->id,
            'entry_date' => $entryDate,
            'business_date' => $entryDate,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'posted_by' => $user->id,
            'reverses_entry_id' => $reversesEntryId,
            'memo' => $memo,
        ]);

        foreach ($prepared as [$accountId, $lineDebit, $lineCredit]) {
            JournalLine::query()->create([
                'business_id' => $businessId,
                'journal_entry_id' => $entry->id,
                'account_id' => $accountId,
                'branch_id' => $branch->id,
                'debit' => $lineDebit,
                'credit' => $lineCredit,
            ]);
        }

        Audit::record($auditAction, $entry);

        return $entry->load('lines');
    }
}

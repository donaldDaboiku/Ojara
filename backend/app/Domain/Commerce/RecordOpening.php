<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Commerce\Models\Customer;
use App\Domain\Commerce\Models\CustomerLedgerEntry;
use App\Domain\Commerce\Models\OpeningBalance;
use App\Domain\Ledger\PostingEngine;
use App\Domain\Tenancy\Models\Branch;
use App\Exceptions\ApiException;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class RecordOpening
{
    public function __construct(private readonly PostingEngine $engine) {}

    /**
     * @param  array{branch_id: int, entry_date: string, cash: string, inventory: string, receivables?: list<array{customer_id: int, amount: string}>}  $data
     */
    public function handle(User $user, int $businessId, array $data): OpeningBalance
    {
        return DB::transaction(function () use ($user, $businessId, $data): OpeningBalance {
            if (OpeningBalance::query()->where('business_id', $businessId)->exists()) {
                throw new ApiException('opening_exists', 'Opening balances are already recorded.', 422);
            }
            if (! Branch::query()->where('business_id', $businessId)->whereKey($data['branch_id'])->exists()) {
                throw new ApiException('branch_not_found', 'The branch is not in this business.', 422);
            }

            $cash = Amounts::parse((string) $data['cash']);
            $inventory = Amounts::parse((string) $data['inventory']);
            $receivables = BigDecimal::zero();
            $people = [];

            foreach ($data['receivables'] ?? [] as $row) {
                $customer = Customer::query()->where('business_id', $businessId)->find($row['customer_id']);
                if (! $customer instanceof Customer) {
                    throw new ApiException('customer_not_found', 'That customer is not in this business.', 422);
                }
                $amount = Amounts::parse((string) $row['amount']);
                if (! $amount->isPositive()) {
                    throw new ApiException('invalid_amount', 'An opening balance must be greater than zero.', 422);
                }
                $receivables = $receivables->plus($amount);
                $people[] = [$customer, $amount];
            }

            $capital = $cash->plus($inventory)->plus($receivables);
            if (! $capital->isPositive()) {
                throw new ApiException('invalid_opening', 'Opening balances need an amount.', 422);
            }

            $opening = OpeningBalance::query()->create([
                'business_id' => $businessId,
                'branch_id' => $data['branch_id'],
                'entry_date' => $data['entry_date'],
                'cash' => Amounts::text($cash),
                'inventory' => Amounts::text($inventory),
                'receivables' => Amounts::text($receivables),
                'capital' => Amounts::text($capital),
            ]);

            $lines = [];
            if ($cash->isPositive()) {
                $lines[] = ['account_id' => Amounts::account($businessId, '1000'), 'debit' => Amounts::text($cash), 'credit' => '0.0000'];
            }
            if ($inventory->isPositive()) {
                $lines[] = ['account_id' => Amounts::account($businessId, '1200'), 'debit' => Amounts::text($inventory), 'credit' => '0.0000'];
            }
            if ($receivables->isPositive()) {
                $lines[] = ['account_id' => Amounts::account($businessId, '1100'), 'debit' => Amounts::text($receivables), 'credit' => '0.0000'];
            }
            $lines[] = ['account_id' => Amounts::account($businessId, '3000'), 'debit' => '0.0000', 'credit' => Amounts::text($capital)];

            $entry = $this->engine->post($businessId, $user, (int) $data['branch_id'], $data['entry_date'], $lines, 'Opening balances', 'opening_balance', (string) $opening->id, 'opening_posted');
            $opening->update(['journal_entry_id' => $entry->id]);

            foreach ($people as [$customer, $amount]) {
                CustomerLedgerEntry::query()->create([
                    'business_id' => $businessId,
                    'customer_id' => $customer->id,
                    'debit' => Amounts::text($amount),
                    'credit' => '0.0000',
                    'source_type' => 'opening_balance',
                    'source_id' => (string) $opening->id,
                    'entry_date' => $data['entry_date'],
                ]);
            }

            return $opening->refresh();
        });
    }
}

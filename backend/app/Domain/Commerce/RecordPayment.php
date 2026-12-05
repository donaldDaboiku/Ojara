<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Commerce\Models\Customer;
use App\Domain\Commerce\Models\CustomerLedgerEntry;
use App\Domain\Commerce\Models\CustomerPayment;
use App\Domain\Ledger\PostingEngine;
use App\Domain\Tenancy\Models\Branch;
use App\Exceptions\ApiException;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class RecordPayment
{
    public function __construct(private readonly PostingEngine $engine) {}

    /**
     * @param  array{branch_id: int, customer_id: int, entry_date: string, amount: string, tender: string}  $data
     */
    public function handle(User $user, int $businessId, array $data): CustomerPayment
    {
        return DB::transaction(function () use ($user, $businessId, $data): CustomerPayment {
            if (! Branch::query()->where('business_id', $businessId)->whereKey($data['branch_id'])->exists()) {
                throw new ApiException('branch_not_found', 'The branch is not in this business.', 422);
            }

            $customer = Customer::query()->where('business_id', $businessId)->find($data['customer_id']);
            if (! $customer instanceof Customer) {
                throw new ApiException('customer_not_found', 'That customer is not in this business.', 422);
            }

            $amount = Amounts::parse((string) $data['amount']);
            if (! $amount->isPositive()) {
                throw new ApiException('invalid_amount', 'The payment must be greater than zero.', 422);
            }

            $balance = $this->balance($businessId, $customer->id);
            $applied = $balance->isPositive() ? BigDecimal::min($amount, $balance) : BigDecimal::zero();
            $deposit = $amount->minus($applied);

            $payment = CustomerPayment::query()->create([
                'business_id' => $businessId,
                'branch_id' => $data['branch_id'],
                'customer_id' => $customer->id,
                'entry_date' => $data['entry_date'],
                'amount' => Amounts::text($amount),
                'applied' => Amounts::text($applied),
                'deposit' => Amounts::text($deposit),
                'tender' => $data['tender'],
            ]);

            $lines = [[
                'account_id' => Amounts::account($businessId, Amounts::tender($data['tender'])),
                'debit' => Amounts::text($amount),
                'credit' => '0.0000',
            ]];
            if ($applied->isPositive()) {
                $lines[] = [
                    'account_id' => Amounts::account($businessId, '1100'),
                    'debit' => '0.0000',
                    'credit' => Amounts::text($applied),
                ];
            }
            if ($deposit->isPositive()) {
                $lines[] = [
                    'account_id' => Amounts::account($businessId, '2100'),
                    'debit' => '0.0000',
                    'credit' => Amounts::text($deposit),
                ];
            }

            $entry = $this->engine->post($businessId, $user, (int) $data['branch_id'], $data['entry_date'], $lines, 'Payment from '.$customer->name, 'customer_payment', (string) $payment->id, 'payment_posted');
            $payment->update(['journal_entry_id' => $entry->id]);

            if ($applied->isPositive()) {
                CustomerLedgerEntry::query()->create([
                    'business_id' => $businessId,
                    'customer_id' => $customer->id,
                    'debit' => '0.0000',
                    'credit' => Amounts::text($applied),
                    'source_type' => 'customer_payment',
                    'source_id' => (string) $payment->id,
                    'entry_date' => $data['entry_date'],
                ]);
            }

            return $payment->refresh();
        });
    }

    private function balance(int $businessId, int $customerId): BigDecimal
    {
        $row = DB::table('customer_ledger_entries')
            ->where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->first();

        return BigDecimal::of((string) ($row->balance ?? '0'));
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Commerce\Models\Supplier;
use App\Domain\Commerce\Models\SupplierLedgerEntry;
use App\Domain\Commerce\Models\SupplierPayment;
use App\Domain\Ledger\PostingEngine;
use App\Domain\Tenancy\Models\Branch;
use App\Exceptions\ApiException;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class RecordSupplierPayment
{
    public function __construct(private readonly PostingEngine $engine) {}

    /**
     * @param  array{branch_id: int, supplier_id: int, entry_date: string, amount: string, tender: string}  $data
     */
    public function handle(User $user, int $businessId, array $data): SupplierPayment
    {
        return DB::transaction(function () use ($user, $businessId, $data): SupplierPayment {
            if (! Branch::query()->where('business_id', $businessId)->whereKey($data['branch_id'])->exists()) {
                throw new ApiException('branch_not_found', 'The branch is not in this business.', 422);
            }
            $supplier = Supplier::query()->where('business_id', $businessId)->find($data['supplier_id']);
            if (! $supplier instanceof Supplier) {
                throw new ApiException('supplier_not_found', 'That supplier is not in this business.', 422);
            }

            $amount = Amounts::parse((string) $data['amount']);
            if (! $amount->isPositive()) {
                throw new ApiException('invalid_amount', 'The payment must be greater than zero.', 422);
            }

            $row = DB::table('supplier_ledger_entries')
                ->where('business_id', $businessId)
                ->where('supplier_id', $supplier->id)
                ->selectRaw('COALESCE(SUM(credit) - SUM(debit), 0) as balance')
                ->first();
            $balance = BigDecimal::of((string) ($row->balance ?? '0'));
            if ($amount->isGreaterThan($balance)) {
                throw new ApiException('payment_exceeds_balance', 'The payment is more than this supplier is owed.', 422);
            }

            $payment = SupplierPayment::query()->create([
                'business_id' => $businessId,
                'branch_id' => $data['branch_id'],
                'supplier_id' => $supplier->id,
                'entry_date' => $data['entry_date'],
                'amount' => Amounts::text($amount),
                'tender' => $data['tender'],
            ]);

            $entry = $this->engine->post($businessId, $user, (int) $data['branch_id'], $data['entry_date'], [
                ['account_id' => Amounts::account($businessId, '2000'), 'debit' => Amounts::text($amount), 'credit' => '0.0000'],
                ['account_id' => Amounts::account($businessId, Amounts::tender($data['tender'])), 'debit' => '0.0000', 'credit' => Amounts::text($amount)],
            ], 'Payment to '.$supplier->name, 'supplier_payment', (string) $payment->id, 'supplier_payment_posted');
            $payment->update(['journal_entry_id' => $entry->id]);

            SupplierLedgerEntry::query()->create([
                'business_id' => $businessId,
                'supplier_id' => $supplier->id,
                'debit' => Amounts::text($amount),
                'credit' => '0.0000',
                'source_type' => 'supplier_payment',
                'source_id' => (string) $payment->id,
                'entry_date' => $data['entry_date'],
            ]);

            return $payment->refresh();
        });
    }
}

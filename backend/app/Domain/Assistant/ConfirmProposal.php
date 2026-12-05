<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use App\Domain\Assistant\Models\AiActionProposal;
use App\Domain\Audit\Audit;
use App\Domain\Commerce\RecordExpense;
use App\Domain\Commerce\RecordPurchase;
use App\Domain\Commerce\RecordSale;
use App\Domain\Ledger\Models\Account;
use App\Domain\Tenancy\Models\Branch;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ConfirmProposal
{
    public function __construct(
        private readonly RecordExpense $expenses,
        private readonly RecordSale $sales,
        private readonly RecordPurchase $purchases,
    ) {}

    public function confirm(User $user, int $businessId, AiActionProposal $proposal): AiActionProposal
    {
        $this->permit($proposal->kind);

        return DB::transaction(function () use ($user, $businessId, $proposal): AiActionProposal {
            $locked = AiActionProposal::query()->whereKey($proposal->id)->lockForUpdate()->first();
            if (! $locked instanceof AiActionProposal) {
                throw new ApiException('proposal_not_found', 'That proposal is not in this business.', 404);
            }
            if ($locked->status === 'confirmed') {
                return $locked;
            }
            if ($locked->status !== 'pending') {
                throw new ApiException('proposal_closed', 'That proposal is no longer waiting.', 422);
            }
            if ($locked->expires_at->isPast()) {
                $locked->update(['status' => 'expired']);
                throw new ApiException('proposal_expired', 'That proposal expired. Ask again.', 422);
            }

            $resultId = match ($locked->kind) {
                'expense' => (string) $this->expenses->handle($user, $businessId, $this->expense($businessId, $locked))->id,
                'purchase' => (string) $this->purchases->handle($user, $businessId, $this->purchase($locked))->id,
                default => (string) $this->sales->handle($user, $businessId, $this->sale($locked))->id,
            };

            $locked->update([
                'status' => 'confirmed',
                'result_type' => $locked->kind,
                'result_id' => $resultId,
            ]);
            Audit::record('ai_proposal_confirmed', $locked, ['result_id' => $resultId], $user->id);

            return $locked->refresh();
        });
    }

    public function reject(User $user, AiActionProposal $proposal): AiActionProposal
    {
        if ($proposal->status !== 'pending') {
            throw new ApiException('proposal_closed', 'That proposal is no longer waiting.', 422);
        }
        $proposal->update(['status' => 'rejected']);
        Audit::record('ai_proposal_rejected', $proposal, [], $user->id);

        return $proposal->refresh();
    }

    private function permit(string $kind): void
    {
        $permission = match ($kind) {
            'expense' => 'expenses.post',
            'purchase' => 'purchases.post',
            default => 'sales.post',
        };
        Gate::authorize($permission);
    }

    /**
     * @return array{branch_id: int, account_id: int, entry_date: string, amount: string, tender: string, memo: string}
     */
    private function expense(int $businessId, AiActionProposal $proposal): array
    {
        $payload = $proposal->payload;
        $code = $payload['account_code'] ?? null;
        $amount = $payload['amount'] ?? null;
        $tender = $payload['tender'] ?? null;
        if (! is_string($code) || ! is_string($amount) || ! is_string($tender)) {
            throw new ApiException('invalid_proposal', 'That expense proposal is incomplete.', 422);
        }
        $accountId = Account::query()->where('business_id', $businessId)->where('code', $code)->value('id');
        if ($accountId === null) {
            throw new ApiException('account_not_found', 'That account is not in this business.', 422);
        }

        return [
            'branch_id' => $this->branchId(),
            'account_id' => (int) $accountId,
            'entry_date' => now()->toDateString(),
            'amount' => $amount,
            'tender' => $tender,
            'memo' => 'Assistant',
        ];
    }

    /**
     * @return array{branch_id: int, entry_date: string, paid: string, tender: string, customer_id?: int|null, lines: list<array{product_id: int, quantity: string, unit_price: string}>}
     */
    private function sale(AiActionProposal $proposal): array
    {
        $payload = $proposal->payload;
        foreach (['product_id', 'quantity', 'unit_price', 'paid', 'tender'] as $key) {
            if (! isset($payload[$key])) {
                throw new ApiException('invalid_proposal', 'That sale proposal is incomplete.', 422);
            }
        }
        $customerId = $payload['customer_id'] ?? null;

        return [
            'branch_id' => $this->branchId(),
            'entry_date' => now()->toDateString(),
            'paid' => (string) $payload['paid'],
            'tender' => (string) $payload['tender'],
            'customer_id' => is_numeric($customerId) ? (int) $customerId : null,
            'lines' => [[
                'product_id' => (int) $payload['product_id'],
                'quantity' => (string) $payload['quantity'],
                'unit_price' => (string) $payload['unit_price'],
            ]],
        ];
    }

    /**
     * @return array{branch_id: int, entry_date: string, paid: string, transport: string, tender: string, supplier_id: int|null, lines: list<array{product_id: int, quantity: string, unit_cost: string}>}
     */
    private function purchase(AiActionProposal $proposal): array
    {
        $payload = $proposal->payload;
        $lines = $payload['lines'] ?? null;
        if (! is_array($lines) || $lines === []) {
            throw new ApiException('invalid_proposal', 'That purchase proposal is incomplete.', 422);
        }
        $prepared = [];
        foreach ($lines as $line) {
            if (! is_array($line) || ! isset($line['product_id'], $line['quantity'], $line['unit_cost'])) {
                throw new ApiException('invalid_proposal', 'That purchase proposal is incomplete.', 422);
            }
            $prepared[] = [
                'product_id' => (int) $line['product_id'],
                'quantity' => (string) $line['quantity'],
                'unit_cost' => (string) $line['unit_cost'],
            ];
        }
        $tender = $payload['tender'] ?? 'cash';
        if (! is_string($tender) || ! in_array($tender, ['cash', 'bank', 'pos'], true)) {
            throw new ApiException('invalid_proposal', 'That purchase proposal is incomplete.', 422);
        }
        $supplierId = $payload['supplier_id'] ?? null;

        return [
            'branch_id' => $this->branchId(),
            'entry_date' => now()->toDateString(),
            'paid' => (string) ($payload['paid'] ?? '0.0000'),
            'transport' => (string) ($payload['transport'] ?? '0.0000'),
            'tender' => $tender,
            'supplier_id' => is_numeric($supplierId) ? (int) $supplierId : null,
            'lines' => $prepared,
        ];
    }

    private function branchId(): int
    {
        $id = Branch::query()->where('is_default', true)->value('id');
        if ($id === null) {
            throw new ApiException('branch_not_found', 'The branch is not in this business.', 422);
        }

        return (int) $id;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use App\Contracts\Ai\IntentExtractor;
use App\Domain\Assistant\Models\AiActionProposal;
use App\Domain\Audit\Audit;
use App\Domain\Commerce\Models\Customer;
use App\Domain\Commerce\Models\Product;
use App\Domain\Ledger\Money;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ProposeMessage
{
    public function __construct(
        private readonly IntentExtractor $extractor,
        private readonly ReadCatalog $catalog,
        private readonly Narrator $narrator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(User $user, int $businessId, string $text): array
    {
        $products = [];
        foreach (Product::query()->get(['id', 'name', 'sell_price']) as $product) {
            $products[] = ['id' => $product->id, 'name' => $product->name, 'sell_price' => (string) $product->sell_price];
        }
        $customers = [];
        foreach (Customer::query()->get(['id', 'name']) as $customer) {
            $customers[] = ['id' => $customer->id, 'name' => $customer->name];
        }

        $intent = $this->extractor->extract($text, $products, $customers);
        if ($intent['outcome'] === 'report') {
            $report = $this->catalog->read((string) ($intent['report'] ?? ''));

            return ['outcome' => 'report', 'message' => $this->narrator->phrase($report), 'report' => $report];
        }
        if ($intent['outcome'] !== 'proposal') {
            return ['outcome' => 'clarify', 'message' => $intent['message']];
        }

        return $this->store(
            $user,
            $businessId,
            (string) $intent['kind'],
            is_array($intent['payload'] ?? null) ? $intent['payload'] : [],
            $text,
            (string) $intent['message'],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function store(User $user, int $businessId, string $kind, array $payload, string $source, string $message): array
    {
        $proposal = DB::transaction(function () use ($user, $businessId, $kind, $payload, $source): AiActionProposal {
            $limit = (int) config('ai.daily_proposal_limit');
            $used = AiActionProposal::query()->whereDate('created_at', Carbon::now()->toDateString())->count();
            if ($used >= $limit) {
                throw new ApiException('quota_exceeded', 'The assistant has reached today\'s limit.', 422);
            }

            $created = AiActionProposal::query()->create([
                'business_id' => $businessId,
                'user_id' => $user->id,
                'status' => 'pending',
                'kind' => $kind,
                'payload' => $payload,
                'source_text' => $source,
                'expires_at' => Carbon::now()->addMinutes((int) config('ai.proposal_minutes')),
            ]);
            Audit::record('ai_proposal_created', $created, ['kind' => $created->kind], $user->id);

            return $created;
        });

        return [
            'outcome' => 'proposal',
            'message' => $message,
            'proposal' => $this->present($proposal),
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function revise(User $user, AiActionProposal $proposal, array $changes): AiActionProposal
    {
        if ($proposal->status !== 'pending') {
            throw new ApiException('proposal_closed', 'That proposal can no longer be changed.', 422);
        }

        return DB::transaction(function () use ($user, $proposal, $changes): AiActionProposal {
            $payload = $proposal->payload;
            foreach (['amount', 'paid', 'quantity', 'unit_price'] as $field) {
                if (isset($changes[$field]) && is_string($changes[$field])) {
                    $payload[$field] = (string) Money::of($changes[$field]);
                }
            }
            $proposal->update(['status' => 'revised']);
            $created = AiActionProposal::query()->create([
                'business_id' => $proposal->business_id,
                'user_id' => $user->id,
                'revision_of' => $proposal->id,
                'status' => 'pending',
                'kind' => $proposal->kind,
                'payload' => $payload,
                'source_text' => $proposal->source_text,
                'expires_at' => Carbon::now()->addMinutes((int) config('ai.proposal_minutes')),
            ]);
            Audit::record('ai_proposal_revised', $created, ['revision_of' => $proposal->id], $user->id);

            return $created;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function present(AiActionProposal $proposal): array
    {
        return [
            'id' => $proposal->id,
            'status' => $proposal->status,
            'kind' => $proposal->kind,
            'payload' => $proposal->payload,
            'source_text' => $proposal->source_text,
            'expires_at' => $proposal->expires_at->toIso8601String(),
            'result_type' => $proposal->result_type,
            'result_id' => $proposal->result_id,
        ];
    }
}

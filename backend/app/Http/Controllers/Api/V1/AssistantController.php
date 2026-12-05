<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Assistant\ConfirmProposal;
use App\Domain\Assistant\Models\AiActionProposal;
use App\Domain\Assistant\ProposeMessage;
use App\Domain\Assistant\ReadReceipt;
use App\Domain\Tenancy\BusinessContext;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AssistantController extends Controller
{
    public function message(Request $request, ProposeMessage $action): JsonResponse
    {
        Gate::authorize('assistant.use');
        $data = $request->validate(['text' => ['required', 'string', 'max:1000']]);

        return response()->json(['data' => $action->handle($this->actor($request), $this->businessId(), $data['text'])]);
    }

    public function receipt(Request $request, ReadReceipt $action): JsonResponse
    {
        Gate::authorize('assistant.use');
        if ($request->hasFile('photo') || $request->hasFile('image')) {
            throw new ApiException('receipt_photo_unavailable', 'A photo of a receipt cannot be read yet. Paste the lines instead.', 422);
        }
        $data = $request->validate(['text' => ['required', 'string', 'max:4000']]);

        return response()->json(['data' => $action->handle($this->actor($request), $this->businessId(), $data['text'])]);
    }

    public function index(ProposeMessage $presenter): JsonResponse
    {
        Gate::authorize('assistant.use');
        $rows = AiActionProposal::query()->orderByDesc('id')->limit(20)->get();

        return response()->json(['data' => $rows->map(fn (AiActionProposal $row): array => $presenter->present($row))->all()]);
    }

    public function confirm(Request $request, AiActionProposal $proposal, ConfirmProposal $action, ProposeMessage $presenter): JsonResponse
    {
        $this->sameBusiness($proposal);
        $confirmed = $action->confirm($this->actor($request), $this->businessId(), $proposal);

        return response()->json(['data' => $presenter->present($confirmed)]);
    }

    public function reject(Request $request, AiActionProposal $proposal, ConfirmProposal $action, ProposeMessage $presenter): JsonResponse
    {
        $this->sameBusiness($proposal);
        Gate::authorize('assistant.use');

        return response()->json(['data' => $presenter->present($action->reject($this->actor($request), $proposal))]);
    }

    public function revise(Request $request, AiActionProposal $proposal, ProposeMessage $action): JsonResponse
    {
        $this->sameBusiness($proposal);
        Gate::authorize('assistant.use');
        $data = $request->validate([
            'amount' => ['nullable', 'string'],
            'paid' => ['nullable', 'string'],
            'quantity' => ['nullable', 'string'],
            'unit_price' => ['nullable', 'string'],
        ]);

        return response()->json(['data' => $action->present($action->revise($this->actor($request), $proposal, $data))], 201);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new ApiException('unauthenticated', 'Sign in again.', 401);
        }

        return $user;
    }

    private function sameBusiness(AiActionProposal $proposal): void
    {
        if ($proposal->business_id !== $this->businessId()) {
            throw new ApiException('proposal_not_found', 'Not found.', 404);
        }
    }

    private function businessId(): int
    {
        $id = app(BusinessContext::class)->id;
        if ($id === null) {
            throw new ApiException('business_not_found', 'Not found.', 404);
        }

        return $id;
    }
}

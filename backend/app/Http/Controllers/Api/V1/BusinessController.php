<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Audit\AuditLog;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Ledger\Money;
use App\Domain\Ledger\PostingEngine;
use App\Domain\Ledger\TrialBalance;
use App\Domain\Tenancy\Actions\ChangeMemberRole;
use App\Domain\Tenancy\Actions\CreateBusiness;
use App\Domain\Tenancy\BusinessContext;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Business;
use App\Domain\Tenancy\Models\BusinessSetting;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Roles;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BusinessController extends Controller
{
    public function __construct(private readonly Roles $roles) {}

    public function index(Request $request): JsonResponse
    {
        $memberships = Membership::query()->where('user_id', $request->user()->id)->with('business')->get();

        $data = [];
        foreach ($memberships as $membership) {
            $business = $membership->business;
            if ($business instanceof Business) {
                $data[] = $this->businessPayload($business, $request);
            }
        }

        return response()->json(['data' => $data]);
    }

    public function store(Request $request, CreateBusiness $action): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', 'in:retail,service,job,hybrid'],
        ]);

        $business = $action->handle($request->user(), $data['name'], $data['type']);

        return response()->json(['data' => $this->businessPayload($business, $request)], 201);
    }

    public function current(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->businessPayload($this->business(), $request)]);
    }

    public function update(Request $request): JsonResponse
    {
        Gate::authorize('business.update');
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'type' => ['sometimes', 'in:retail,service,job,hybrid'],
        ]);
        $business = $this->business();
        $business->update($data);

        return response()->json(['data' => $this->businessPayload($business->refresh(), $request)]);
    }

    public function branches(): JsonResponse
    {
        return response()->json(['data' => Branch::query()->get(['id', 'name', 'is_default'])]);
    }

    public function branch(Branch $branch): JsonResponse
    {
        return response()->json(['data' => $branch->only(['id', 'name', 'is_default'])]);
    }

    public function settings(): JsonResponse
    {
        $settings = BusinessSetting::query()->where('business_id', app(BusinessContext::class)->id)->firstOrFail();

        return response()->json(['data' => $this->settingsPayload($settings)]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        Gate::authorize('settings.update');
        $data = $request->validate([
            'currency' => ['sometimes', 'in:NGN'],
            'timezone' => ['sometimes', 'timezone'],
            'business_day_cutoff' => ['sometimes', 'date_format:H:i:s'],
            'allow_negative_stock' => ['sometimes', 'boolean'],
            'vat_enabled' => ['sometimes', 'boolean'],
        ]);
        $settings = BusinessSetting::query()->where('business_id', app(BusinessContext::class)->id)->firstOrFail();
        $settings->update($data);

        return response()->json(['data' => $this->settingsPayload($settings->refresh())]);
    }

    public function accounts(): JsonResponse
    {
        return response()->json([
            'data' => Account::query()->orderBy('code')->get(['id', 'code', 'name', 'type']),
        ]);
    }

    public function members(): JsonResponse
    {
        $businessId = (int) app(BusinessContext::class)->id;
        $members = Membership::query()->where('business_id', $businessId)->with('user')->get();
        $data = [];

        foreach ($members as $membership) {
            $user = $membership->user;
            if (! $user instanceof User) {
                continue;
            }

            $data[] = [
                'id' => $membership->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'role' => $this->roles->nameFor($user, $businessId),
            ];
        }

        return response()->json(['data' => $data]);
    }

    public function addMember(Request $request, ChangeMemberRole $action): JsonResponse
    {
        Gate::authorize('members.manage');
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'role' => ['required', 'in:'.implode(',', Roles::NAMES)],
        ]);
        $membership = $action->add((int) app(BusinessContext::class)->id, $data['phone'], $data['role']);

        return response()->json(['data' => [
            'id' => $membership->id,
            'role' => $data['role'],
        ]], 201);
    }

    public function updateMember(Request $request, int $id, ChangeMemberRole $action): JsonResponse
    {
        Gate::authorize('members.manage');
        $data = $request->validate(['role' => ['required', 'in:'.implode(',', Roles::NAMES)]]);
        $membership = Membership::query()
            ->where('business_id', app(BusinessContext::class)->id)
            ->with('user')
            ->find($id);

        if (! $membership) {
            throw new ApiException('not_found', 'Not found.', 404);
        }

        $action->change($membership, $data['role']);

        return response()->json(['data' => ['id' => $membership->id, 'role' => $data['role']]]);
    }

    public function trialBalance(TrialBalance $trialBalance): JsonResponse
    {
        Gate::authorize('trial-balance.view');

        return response()->json(['data' => $trialBalance->report()]);
    }

    public function audit(): JsonResponse
    {
        Gate::authorize('audit.view');
        $logs = AuditLog::query()
            ->where('business_id', app(BusinessContext::class)->id)
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'data' => $logs->items(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ]);
    }

    public function storeJournal(Request $request, PostingEngine $engine): JsonResponse
    {
        Gate::authorize('journal.post');
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'entry_date' => ['required', 'date'],
            'memo' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer'],
            'lines.*.debit' => ['required', 'string'],
            'lines.*.credit' => ['required', 'string'],
        ]);

        $entry = $engine->post(
            (int) app(BusinessContext::class)->id,
            $request->user(),
            (int) $data['branch_id'],
            $data['entry_date'],
            $data['lines'],
            $data['memo'] ?? null,
        );

        return response()->json(['data' => $this->entryPayload($entry)], 201);
    }

    public function reverseJournal(Request $request, JournalEntry $journalEntry, PostingEngine $engine): JsonResponse
    {
        Gate::authorize('journal.post');
        $entry = $engine->reverse($journalEntry, $request->user());

        return response()->json(['data' => $this->entryPayload($entry)], 201);
    }

    private function business(): Business
    {
        $business = Business::query()->find(app(BusinessContext::class)->id);
        if (! $business) {
            throw new ApiException('business_not_found', 'Not found.', 404);
        }

        return $business;
    }

    /**
     * @return array<string, mixed>
     */
    private function businessPayload(Business $business, Request $request): array
    {
        return [
            'id' => $business->id,
            'name' => $business->name,
            'type' => $business->type,
            'role' => $this->roles->nameFor($request->user(), $business->id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsPayload(BusinessSetting $settings): array
    {
        return [
            'currency' => $settings->currency,
            'timezone' => $settings->timezone,
            'business_day_cutoff' => $settings->business_day_cutoff,
            'allow_negative_stock' => $settings->allow_negative_stock,
            'vat_enabled' => $settings->vat_enabled,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function entryPayload(JournalEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'branch_id' => $entry->branch_id,
            'entry_date' => $entry->entry_date->toDateString(),
            'business_date' => $entry->business_date->toDateString(),
            'source_type' => $entry->source_type,
            'source_id' => $entry->source_id,
            'reverses_entry_id' => $entry->reverses_entry_id,
            'memo' => $entry->memo,
            'lines' => $entry->lines->map(fn (JournalLine $line) => [
                'id' => $line->id,
                'account_id' => $line->account_id,
                'debit' => Money::format((string) $line->debit),
                'credit' => Money::format((string) $line->credit),
            ])->values(),
        ];
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Commitment;
use App\Models\Ledger;
use App\Services\FamilyNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LedgerController extends Controller
{
    private const TYPES = ['earning', 'deduction', 'bonus', 'adjustment'];

    public function childIndex(Request $request, int $childId): JsonResponse
    {
        $family = $request->user()->family;
        $child = $family?->children()->find($childId);

        if (! $family || ! $child) {
            return response()->json([
                'message' => 'This child was not found in your family.',
            ], $family ? 404 : 409);
        }

        $ledger = $this->joinedLedgerQuery()
            ->where('ledgers.child_id', $child->id)
            ->orderByDesc('ledgers.created_at')
            ->orderByDesc('ledgers.id')
            ->limit(50)
            ->get();

        $startOfWeek = now()->startOfWeek()->toDateTimeString();
        $startOfMonth = now()->startOfMonth()->toDateTimeString();
        $startOfDay = now()->startOfDay()->toDateTimeString();

        $totals = $child->ledgers()
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN type IN (?, ?) AND tp_amount > 0 AND created_at >= ? THEN tp_amount ELSE 0 END), 0) as earned_this_week,
                COALESCE(SUM(CASE WHEN type IN (?, ?) AND tp_amount > 0 AND created_at >= ? THEN tp_amount ELSE 0 END), 0) as earned_this_month,
                COALESCE(SUM(CASE WHEN type = ? AND created_at >= ? THEN tp_amount ELSE 0 END), 0) as deducted_this_week,
                COALESCE(SUM(CASE WHEN type = ? AND created_at >= ? THEN tp_amount ELSE 0 END), 0) as deducted_today',
                [
                    'earning',
                    'bonus',
                    $startOfWeek,
                    'earning',
                    'bonus',
                    $startOfMonth,
                    'deduction',
                    $startOfWeek,
                    'deduction',
                    $startOfDay,
                ],
            )
            ->first();

        return response()->json([
            'child' => $child->only(['id', 'name', 'date_of_birth', 'avatar', 'monthly_savings_goal']),
            'summary' => [
                'current_balance' => (int) ($child->trust_points_balance ?? 0),
                'earned_this_week' => (int) ($totals->earned_this_week ?? 0),
                'earned_this_month' => (int) ($totals->earned_this_month ?? 0),
                'deducted_this_week' => abs((int) ($totals->deducted_this_week ?? 0)),
                'deducted_today' => abs((int) ($totals->deducted_today ?? 0)),
                'monthly_savings_goal' => (int) $child->monthly_savings_goal,
            ],
            'ledger' => $ledger->map(fn ($entry) => $this->serializeJoinedEntry($entry, $child->name, $child->avatar)),
        ]);
    }

    public function familyIndex(Request $request): JsonResponse
    {
        $family = $request->user()->family;

        if (! $family) {
            return response()->json([
                'message' => 'This account is not associated with a family.',
            ], 409);
        }

        $validated = $request->validate([
            'type' => ['sometimes', 'required', 'string', Rule::in(self::TYPES)],
            'child_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('children', 'id')->where('family_id', $family->id),
            ],
        ]);

        $entries = $this->joinedLedgerQuery()
            ->join('children', 'children.id', '=', 'ledgers.child_id')
            ->addSelect([
                'children.name as child_name',
                'children.avatar as child_avatar',
            ])
            ->where('children.family_id', $family->id)
            ->when(
                isset($validated['type']),
                fn ($query) => $query->where('ledgers.type', $validated['type']),
            )
            ->when(
                isset($validated['child_id']),
                fn ($query) => $query->where('ledgers.child_id', $validated['child_id']),
            )
            ->orderByDesc('ledgers.created_at')
            ->orderByDesc('ledgers.id')
            ->limit(100)
            ->get();

        return response()->json([
            'ledger' => $entries->map(fn ($entry) => $this->serializeJoinedEntry($entry)),
        ]);
    }

    public function store(Request $request, int $childId): JsonResponse
    {
        return DB::transaction(function () use ($request, $childId) {
            $family = $request->user()->family;
            $child = $family?->children()->whereKey($childId)->lockForUpdate()->first();

            if (! $family || ! $child) {
                return response()->json([
                    'message' => 'This child was not found in your family.',
                ], $family ? 404 : 409);
            }

            $validated = $request->validate([
                'type' => ['required', 'string', Rule::in(self::TYPES)],
                'tp_amount' => [
                    Rule::requiredIf(fn () => in_array($request->input('type'), ['bonus', 'adjustment'], true)),
                    'integer',
                    'between:-2147483647,2147483647',
                ],
                'commitment_id' => [
                    Rule::requiredIf(fn () => in_array($request->input('type'), ['earning', 'deduction'], true)),
                    'integer',
                    'nullable',
                ],
                'remarks' => ['nullable', 'string', 'max:2000'],
            ]);

            $type = $validated['type'];
            $amount = (int) ($validated['tp_amount'] ?? 0);
            $commitment = null;

            if (in_array($type, ['earning', 'deduction'], true)) {
                $commitment = $this->findFamilyCommitment($family->id, (int) $validated['commitment_id']);

                if (! $commitment) {
                    return response()->json([
                        'message' => 'This activity was not found in your family.',
                    ], 404);
                }

                $assignment = $this->findChildAssignment($child->id, $commitment->id);

                if (! $assignment) {
                    return response()->json([
                        'message' => 'This activity is not assigned to this child.',
                    ], 422);
                }

                $defaultReward = (int) (
                    $assignment->tp_override ?? $commitment->default_tp
                );
                $amount = (int) ($validated['tp_amount'] ?? (
                    $type === 'earning' ? $defaultReward : $commitment->suggested_deduction
                ));

                if ($amount < 1) {
                    return response()->json([
                        'message' => $type === 'earning'
                            ? 'The award amount must be a positive number of TP.'
                            : 'This activity has no suggested deduction. Enter a deduction amount.',
                    ], 422);
                }
            }

            if ($type === 'deduction') {
                if ($amount < 1) {
                    return response()->json([
                        'message' => 'A deduction must be a positive number of TP.',
                    ], 422);
                }

                $dailyDeductions = abs((int) $child->ledgers()
                    ->where('type', 'deduction')
                    ->where('created_at', '>=', now()->startOfDay())
                    ->sum('tp_amount'));
                $deductionCap = (int) $family->daily_deduction_cap;

                if ($dailyDeductions + $amount > $deductionCap) {
                    return response()->json([
                        'message' => "This deduction exceeds the family's daily limit of {$deductionCap} TP.",
                    ], 422);
                }

                $amount *= -1;
            } elseif ($type === 'bonus' && $amount < 1) {
                return response()->json([
                    'message' => 'A bonus must be a positive number of TP.',
                ], 422);
            }

            if ($type === 'adjustment' && trim((string) ($validated['remarks'] ?? '')) === '') {
                return response()->json([
                    'message' => 'Add a reason for this point adjustment.',
                ], 422);
            }

            $entry = $child->ledgers()->create([
                'recorded_by' => $request->user()->id,
                'commitment_id' => $commitment?->id,
                'type' => $type,
                'tp_amount' => $amount,
                'conversion_rate_snapshot' => $family->conversion_rate,
                'remarks' => $validated['remarks'] ?? null,
            ]);

            $entry->setRelation('child', $child);
            $entry->setRelation('recordedBy', $request->user());
            if ($commitment) {
                $commitment->loadMissing('category');
                $entry->setRelation('commitment', $commitment);
            }
            $child->increment('trust_points_balance', $amount);
            app(FamilyNotificationService::class)->notifyFamilyParents(
                $family,
                $request->user(),
                'points_recorded',
                'Points recorded for '.$child->name,
                $request->user()->name.' recorded '.($amount > 0 ? '+' : '').$amount.' TP.',
                ['child_id' => $child->id, 'ledger_id' => $entry->id, 'type' => $type],
            );

            return response()->json([
                'message' => 'Point activity recorded successfully.',
                'ledger' => $this->serializeEntry($entry),
                'current_balance' => (int) $child->trust_points_balance,
            ], 201);
        });
    }

    public function storeBatch(Request $request, int $childId): JsonResponse
    {
        return DB::transaction(function () use ($request, $childId) {
            $family = $request->user()->family;
            $child = $family?->children()->whereKey($childId)->lockForUpdate()->first();

            if (! $family || ! $child) {
                return response()->json([
                    'message' => 'This child was not found in your family.',
                ], $family ? 404 : 409);
            }

            $validated = $request->validate([
                'entries' => ['required', 'array', 'min:1'],
                'entries.*.type' => ['required', 'string', Rule::in(['earning', 'deduction'])],
                'entries.*.commitment_id' => ['required', 'integer'],
                'entries.*.tp_amount' => ['sometimes', 'integer', 'between:1,2147483647'],
                'remarks' => ['nullable', 'string', 'max:2000'],
            ]);

            $created = [];
            $deductedToday = abs((int) $child->ledgers()
                ->where('type', 'deduction')
                ->where('created_at', '>=', now()->startOfDay())
                ->sum('tp_amount'));
            $deductionCap = (int) $family->daily_deduction_cap;
            $commitmentIds = collect($validated['entries'])->pluck('commitment_id')->unique()->values();
            $commitments = Commitment::query()
                ->with('category')
                ->whereIn('id', $commitmentIds)
                ->where(function ($query) use ($family) {
                    $query->whereNull('family_id')
                        ->orWhere('family_id', $family->id);
                })
                ->whereHas('category', function ($query) use ($family) {
                    $query->whereNull('family_id')
                        ->orWhere('family_id', $family->id);
                })
                ->get()
                ->keyBy('id');
            $assignments = DB::table('child_commitment')
                ->where('child_id', $child->id)
                ->whereIn('commitment_id', $commitmentIds)
                ->get()
                ->keyBy('commitment_id');

            foreach ($validated['entries'] as $index => $entryInput) {
                $type = $entryInput['type'];
                $commitment = $commitments->get($entryInput['commitment_id']);

                if (! $commitment) {
                    return response()->json([
                        'message' => 'This activity was not found in your family.',
                    ], 404);
                }

                $assignment = $assignments->get($commitment->id);

                if (! $assignment) {
                    return response()->json([
                        'message' => 'This activity is not assigned to this child.',
                    ], 422);
                }

                $defaultReward = (int) (
                    $assignment->tp_override ?? $commitment->default_tp
                );
                $amount = (int) ($entryInput['tp_amount'] ?? (
                    $type === 'earning' ? $defaultReward : $commitment->suggested_deduction
                ));

                if ($amount < 1) {
                    return response()->json([
                        'message' => $type === 'earning'
                            ? 'The award amount must be a positive number of TP.'
                            : "Activity \"{$commitment->title}\" has no suggested deduction.",
                    ], 422);
                }

                if ($type === 'deduction') {
                    if ($deductedToday + $amount > $deductionCap) {
                        return response()->json([
                            'message' => "These deductions exceed the family's daily limit of {$deductionCap} TP.",
                        ], 422);
                    }

                    $deductedToday += $amount;
                    $signedAmount = $amount * -1;
                } else {
                    $signedAmount = $amount;
                }

                $entry = $child->ledgers()->create([
                    'recorded_by' => $request->user()->id,
                    'commitment_id' => $commitment->id,
                    'type' => $type,
                    'tp_amount' => $signedAmount,
                    'conversion_rate_snapshot' => $family->conversion_rate,
                    'remarks' => $validated['remarks'] ?? null,
                ]);
                $entry->setRelation('child', $child);
                $entry->setRelation('recordedBy', $request->user());
                $entry->setRelation('commitment', $commitment);
                $created[] = $this->serializeEntry($entry);
            }

            $totalTp = collect($created)->sum('tp_amount');
            $child->increment('trust_points_balance', $totalTp);
            app(FamilyNotificationService::class)->notifyFamilyParents(
                $family,
                $request->user(),
                'points_recorded',
                'Points recorded for '.$child->name,
                $request->user()->name.' recorded '.count($created).' Trust Point updates ('.($totalTp > 0 ? '+' : '').$totalTp.' TP).',
                ['child_id' => $child->id, 'count' => count($created)],
            );

            return response()->json([
                'message' => 'Trust Points recorded successfully.',
                'ledger' => $created,
                'current_balance' => (int) $child->trust_points_balance,
            ], 201);
        });
    }

    private function findFamilyCommitment(int $familyId, int $commitmentId): ?Commitment
    {
        return Commitment::query()
            ->with('category')
            ->whereKey($commitmentId)
            ->where(function ($query) use ($familyId) {
                $query->whereNull('family_id')
                    ->orWhere('family_id', $familyId);
            })
            ->whereHas('category', function ($query) use ($familyId) {
                $query->whereNull('family_id')
                    ->orWhere('family_id', $familyId);
            })
            ->first();
    }

    private function findChildAssignment(int $childId, int $commitmentId): ?object
    {
        return DB::table('child_commitment')
            ->where('child_id', $childId)
            ->where('commitment_id', $commitmentId)
            ->first();
    }

    private function serializeEntry(Ledger $entry): array
    {
        return [
            'id' => $entry->id,
            'child_id' => $entry->child_id,
            'child_name' => $entry->child?->name,
            'child_avatar' => $entry->child?->avatar,
            'type' => $entry->type,
            'tp_amount' => (int) $entry->tp_amount,
            'conversion_rate_snapshot' => (float) $entry->conversion_rate_snapshot,
            'remarks' => $entry->remarks,
            'created_at' => $entry->created_at?->toISOString(),
            'recorded_by' => $entry->recordedBy?->name,
            'activity' => $entry->commitment ? [
                'title' => $entry->commitment->title,
                'category' => $entry->commitment->category?->name,
            ] : null,
        ];
    }

    private function joinedLedgerQuery()
    {
        return DB::table('ledgers')
            ->leftJoin('commitments', 'commitments.id', '=', 'ledgers.commitment_id')
            ->leftJoin('categories', 'categories.id', '=', 'commitments.category_id')
            ->leftJoin('users', 'users.id', '=', 'ledgers.recorded_by')
            ->select([
                'ledgers.id',
                'ledgers.child_id',
                'ledgers.type',
                'ledgers.tp_amount',
                'ledgers.conversion_rate_snapshot',
                'ledgers.remarks',
                'ledgers.created_at',
                'commitments.title as activity_title',
                'categories.name as activity_category',
                'users.name as recorded_by_name',
            ]);
    }

    private function serializeJoinedEntry(object $entry, ?string $childName = null, ?string $childAvatar = null): array
    {
        return [
            'id' => $entry->id,
            'child_id' => $entry->child_id,
            'child_name' => $childName ?? ($entry->child_name ?? null),
            'child_avatar' => $childAvatar ?? ($entry->child_avatar ?? null),
            'type' => $entry->type,
            'tp_amount' => (int) $entry->tp_amount,
            'conversion_rate_snapshot' => (float) $entry->conversion_rate_snapshot,
            'remarks' => $entry->remarks,
            'created_at' => $entry->created_at
                ? \Illuminate\Support\Carbon::parse($entry->created_at)->toISOString()
                : null,
            'recorded_by' => $entry->recorded_by_name,
            'activity' => $entry->activity_title ? [
                'title' => $entry->activity_title,
                'category' => $entry->activity_category,
            ] : null,
        ];
    }
}

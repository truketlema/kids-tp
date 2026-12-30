<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Child;
use App\Services\FamilyActivityResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class ChildController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $family = $request->user()->family;

        if (! $family) {
            return response()->json([
                'message' => 'This account is not associated with a family.',
            ], 409);
        }

        $children = $family->children()
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'date_of_birth',
                'avatar',
                'budget_allocation',
                'monthly_savings_goal',
                'trust_points_balance',
            ])
            ->map(function (Child $child) {
                $child->trust_points_balance = (int) ($child->trust_points_balance ?? 0);

                return $child;
            });

        return response()->json([
            'children' => $children,
        ]);
    }

    public function store(Request $request, FamilyActivityResolver $activities): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'date_of_birth' => ['required', 'date', 'before_or_equal:today'],
            'avatar' => ['nullable', 'string', Rule::in(Child::AVATARS)],
            'monthly_savings_goal' => ['sometimes', 'required', 'integer', 'between:1,2147483647'],
            'activities' => ['sometimes', 'array', 'min:1'],
            'activities.*.id' => ['required', 'integer'],
            'activities.*.tp_override' => ['required', 'integer', 'between:1,4294967295'],
        ]);

        $family = $request->user()->family;

        if (! $family) {
            return response()->json([
                'message' => 'This account is not associated with a family.',
            ], 409);
        }

        $assignments = $validated['activities'] ?? null;
        unset($validated['activities']);

        try {
            $child = DB::transaction(function () use ($family, $validated, $assignments, $activities, $request) {
                $child = $family->children()->create($validated);

                if ($assignments !== null) {
                    $activities->assignMany(
                        $family,
                        $child,
                        $request->user(),
                        $assignments,
                    );
                }

                return $child;
            });
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 404);
        }

        return response()->json([
            'message' => 'Child added successfully.',
            'child' => $child->fresh(),
        ], 201);
    }

    public function update(Request $request, int $childId): JsonResponse
    {
        $family = $request->user()->family;

        if (! $family) {
            return response()->json([
                'message' => 'This account is not associated with a family.',
            ], 409);
        }

        $child = $family->children()->find($childId);

        if (! $child) {
            return response()->json([
                'message' => 'This child was not found in your family.',
            ], 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'date_of_birth' => ['sometimes', 'required', 'date', 'before_or_equal:today'],
            'avatar' => ['sometimes', 'nullable', 'string', Rule::in(Child::AVATARS)],
            'monthly_savings_goal' => ['sometimes', 'required', 'integer', 'between:1,2147483647'],
        ]);

        if ($validated === []) {
            return response()->json([
                'message' => 'Provide at least one child detail to update.',
            ], 422);
        }

        $child->fill($validated)->save();

        return response()->json([
            'message' => 'Child details updated successfully.',
            'child' => $child->fresh(),
        ]);
    }

    public function destroy(Request $request, int $childId): JsonResponse
    {
        $family = $request->user()->family;

        if (! $family) {
            return response()->json([
                'message' => 'This account is not associated with a family.',
            ], 409);
        }

        $child = $family->children()->find($childId);

        if (! $child) {
            return response()->json([
                'message' => 'This child was not found in your family.',
            ], 404);
        }

        if ($child->ledgers()->exists()) {
            return response()->json([
                'message' => 'This child has ledger history and cannot be removed.',
            ], 409);
        }

        $child->delete();

        return response()->json([
            'message' => 'Child removed successfully.',
        ]);
    }

    public function updateAllocation(Request $request, int $childId): JsonResponse
    {
        $family = $request->user()->family;

        if (! $family) {
            return response()->json([
                'message' => 'This account is not associated with a family.',
            ], 409);
        }

        $child = $family->children()->find($childId);

        if (! $child) {
            return response()->json([
                'message' => 'This child was not found in your family.',
            ], 404);
        }

        if ($request->exists('allocation') && $request->input('allocation') === null) {
            $child->budget_allocation = null;
            $child->save();

            return response()->json([
                'message' => 'The fixed budget allocation was restored.',
                'allocation' => null,
            ]);
        }

        $validated = $request->validate([
            'allocation' => [
                'required',
                'array:long_term_savings,planned_purchase,discretionary_spending,reserve',
            ],
            'allocation.long_term_savings' => ['required', 'integer', 'between:0,100'],
            'allocation.planned_purchase' => ['required', 'integer', 'between:0,100'],
            'allocation.discretionary_spending' => ['required', 'integer', 'between:0,100'],
            'allocation.reserve' => ['required', 'integer', 'between:0,100'],
        ]);

        if (array_sum($validated['allocation']) !== 100) {
            return response()->json([
                'message' => 'The allocation percentages must total 100%.',
            ], 422);
        }

        $child->budget_allocation = $validated['allocation'];
        $child->save();

        return response()->json([
            'message' => 'Budget allocation saved successfully.',
            'allocation' => $child->budget_allocation,
        ]);
    }
}

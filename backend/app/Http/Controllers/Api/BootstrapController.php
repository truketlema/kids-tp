<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Child;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BootstrapController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user()->loadMissing('family.users:id,family_id,name,email,phone');
        $family = $user->family;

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
                $child->trust_points_balance = (int) $child->trust_points_balance;

                return $child;
            });

        return response()->json([
            'user' => $user,
            'children' => $children,
            'unread_count' => $user->unreadNotifications()->count(),
        ]);
    }
}

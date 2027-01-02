<?php

namespace App\Services;

use App\Models\Child;
use App\Models\User;

class FamilyBootstrap
{
    public static function payload(User $user): array
    {
        $user->loadMissing('family.users:id,family_id,name,email,phone');
        $family = $user->family;

        $children = $family
            ? $family->children()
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
                })
            : collect();

        return [
            'user' => $user,
            'children' => $children,
            'unread_count' => $user->unreadNotifications()->count(),
        ];
    }
}

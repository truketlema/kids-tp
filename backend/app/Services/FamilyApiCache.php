<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

class FamilyApiCache
{
    public static function version(?int $familyId): int
    {
        if (! $familyId) {
            return 1;
        }

        return (int) Cache::get(self::versionKey($familyId), 1);
    }

    public static function bump(?int $familyId): void
    {
        if (! $familyId) {
            return;
        }

        $key = self::versionKey($familyId);

        if (! Cache::has($key)) {
            Cache::forever($key, 1);
        }

        Cache::increment($key);
    }

    public static function forgetUser(?User $user): void
    {
        if (! $user) {
            return;
        }

        \App\Models\PersonalAccessToken::forgetCachedTokensForUser($user);
        self::bump($user->family_id);
    }

    private static function versionKey(int $familyId): string
    {
        return 'api:family:'.$familyId.':version';
    }
}

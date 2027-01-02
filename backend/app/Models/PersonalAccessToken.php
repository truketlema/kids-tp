<?php

namespace App\Models;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

class PersonalAccessToken extends SanctumPersonalAccessToken
{
    public static function findToken($token)
    {
        $plainText = str_contains($token, '|')
            ? explode('|', $token, 2)[1]
            : $token;
        $cacheKey = static::cacheKey($plainText);
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return static::fromCachePayload($cached);
        }

        $accessToken = static::findTokenFromDatabase($token);

        if ($accessToken) {
            Cache::put($cacheKey, static::toCachePayload($accessToken), now()->addSeconds(30));
        }

        return $accessToken;
    }

    public static function forgetCachedToken(?string $hashedToken): void
    {
        if (is_string($hashedToken) && $hashedToken !== '') {
            Cache::forget(static::cacheKeyFromHash($hashedToken));
        }
    }

    public static function forgetCachedTokensForUser(User $user): void
    {
        foreach ($user->tokens()->pluck('token') as $hashedToken) {
            static::forgetCachedToken($hashedToken);
        }
    }

    protected static function cacheKey(string $plainText): string
    {
        return static::cacheKeyFromHash(hash('sha256', $plainText));
    }

    protected static function cacheKeyFromHash(string $hashedToken): string
    {
        return 'sanctum:token:'.$hashedToken;
    }

    protected static function findTokenFromDatabase(string $token): ?self
    {
        if (! str_contains($token, '|')) {
            $accessToken = parent::findToken($token);
            $accessToken?->tokenable?->loadMissing('family.users:id,family_id,name,email,phone');

            return $accessToken instanceof self ? $accessToken : null;
        }

        [$id, $plainText] = explode('|', $token, 2);

        if (! ctype_digit((string) $id)) {
            return null;
        }

        $row = DB::table('personal_access_tokens')
            ->join('users', function ($join) {
                $join->on('users.id', '=', 'personal_access_tokens.tokenable_id')
                    ->where('personal_access_tokens.tokenable_type', User::class);
            })
            ->leftJoin('families', 'families.id', '=', 'users.family_id')
            ->where('personal_access_tokens.id', $id)
            ->first([
                'personal_access_tokens.id as token_id',
                'personal_access_tokens.tokenable_type',
                'personal_access_tokens.tokenable_id',
                'personal_access_tokens.name as token_name',
                'personal_access_tokens.token as token_hash',
                'personal_access_tokens.abilities',
                'personal_access_tokens.last_used_at',
                'personal_access_tokens.expires_at',
                'personal_access_tokens.created_at as token_created_at',
                'personal_access_tokens.updated_at as token_updated_at',
                'users.id as user_id',
                'users.name as user_name',
                'users.username',
                'users.email',
                'users.email_verified_at',
                'users.password',
                'users.remember_token',
                'users.family_id',
                'users.phone',
                'users.pending_email',
                'users.email_verification_code_hash',
                'users.email_change_expires_at',
                'users.notification_preferences',
                'users.created_at as user_created_at',
                'users.updated_at as user_updated_at',
                'families.id as family_pk',
                'families.family_name',
                'families.conversion_rate',
                'families.daily_deduction_cap',
                'families.created_at as family_created_at',
                'families.updated_at as family_updated_at',
            ]);

        if (! $row || ! hash_equals($row->token_hash, hash('sha256', $plainText))) {
            return null;
        }

        $accessToken = (new static)->newFromBuilder([
            'id' => $row->token_id,
            'tokenable_type' => $row->tokenable_type,
            'tokenable_id' => $row->tokenable_id,
            'name' => $row->token_name,
            'token' => $row->token_hash,
            'abilities' => $row->abilities,
            'last_used_at' => $row->last_used_at,
            'expires_at' => $row->expires_at,
            'created_at' => $row->token_created_at,
            'updated_at' => $row->token_updated_at,
        ]);

        $user = (new User)->newFromBuilder([
            'id' => $row->user_id,
            'name' => $row->user_name,
            'username' => $row->username,
            'email' => $row->email,
            'email_verified_at' => $row->email_verified_at,
            'password' => $row->password,
            'remember_token' => $row->remember_token,
            'family_id' => $row->family_id,
            'phone' => $row->phone,
            'pending_email' => $row->pending_email,
            'email_verification_code_hash' => $row->email_verification_code_hash,
            'email_change_expires_at' => $row->email_change_expires_at,
            'notification_preferences' => $row->notification_preferences,
            'created_at' => $row->user_created_at,
            'updated_at' => $row->user_updated_at,
        ]);

        if ($row->family_pk) {
            $family = (new Family)->newFromBuilder([
                'id' => $row->family_pk,
                'family_name' => $row->family_name,
                'conversion_rate' => $row->conversion_rate,
                'daily_deduction_cap' => $row->daily_deduction_cap,
                'created_at' => $row->family_created_at,
                'updated_at' => $row->family_updated_at,
            ]);
            $family->setRelation(
                'users',
                User::query()
                    ->where('family_id', $family->id)
                    ->orderBy('id')
                    ->get(['id', 'family_id', 'name', 'email', 'phone']),
            );
            $user->setRelation('family', $family);
        }

        $accessToken->setRelation('tokenable', $user);

        return $accessToken;
    }

    protected static function toCachePayload(self $accessToken): array
    {
        $user = $accessToken->tokenable;
        $family = $user?->family;

        return [
            'token' => $accessToken->getAttributes(),
            'user' => $user?->getAttributes(),
            'family' => $family?->getAttributes(),
            'family_users' => $family?->relationLoaded('users')
                ? $family->users->map->getAttributes()->all()
                : null,
        ];
    }

    protected static function fromCachePayload(array $payload): ?self
    {
        if (! isset($payload['token'], $payload['user']) || ! is_array($payload['token']) || ! is_array($payload['user'])) {
            return null;
        }

        $accessToken = (new static)->newFromBuilder($payload['token']);
        $user = (new User)->newFromBuilder($payload['user']);

        if (isset($payload['family']) && is_array($payload['family'])) {
            $family = (new Family)->newFromBuilder($payload['family']);

            if (isset($payload['family_users']) && is_array($payload['family_users'])) {
                $family->setRelation(
                    'users',
                    User::hydrate($payload['family_users']),
                );
            }

            $user->setRelation('family', $family);
        }

        $accessToken->setRelation('tokenable', $user);

        return $accessToken;
    }
}

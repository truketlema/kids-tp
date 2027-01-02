<?php

namespace App\Http\Middleware;

use App\Services\FamilyApiCache;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class CacheAuthenticatedApiReads
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $familyId = $user?->family_id;

        if ($request->isMethod('GET') && $user && $familyId) {
            $cacheKey = $this->cacheKey($request, (int) $user->id, (int) $familyId);
            $cached = Cache::get($cacheKey);

            if (is_array($cached) && isset($cached['content'], $cached['status'])) {
                return response($cached['content'], (int) $cached['status'], [
                    'Content-Type' => 'application/json',
                ]);
            }

            $response = $next($request);

            if ($response->getStatusCode() === 200) {
                Cache::put($cacheKey, [
                    'content' => $response->getContent(),
                    'status' => 200,
                ], now()->addSeconds(20));
            }

            return $response;
        }

        $response = $next($request);

        if ($user && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            FamilyApiCache::forgetUser($user);
        }

        return $response;
    }

    private function cacheKey(Request $request, int $userId, int $familyId): string
    {
        return implode(':', [
            'api:read',
            $familyId,
            FamilyApiCache::version($familyId),
            $userId,
            sha1($request->getRequestUri()),
        ]);
    }
}

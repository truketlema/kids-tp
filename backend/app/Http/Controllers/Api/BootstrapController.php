<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FamilyBootstrap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BootstrapController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->family) {
            return response()->json([
                'message' => 'This account is not associated with a family.',
            ], 409);
        }

        return response()->json(FamilyBootstrap::payload($user));
    }
}

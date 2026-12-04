<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

class TokenController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken();

        $tokens = $request->user()->tokens()->latest('id')->get()->map(fn (PersonalAccessToken $token) => [
            'id' => $token->id,
            'name' => $token->name,
            'last_used_at' => $token->last_used_at?->toIso8601String(),
            'created_at' => $token->created_at->toIso8601String(),
            'current' => $token->is($current),
        ]);

        return response()->json(['data' => $tokens]);
    }

    public function destroy(Request $request, int $token): Response
    {
        // Looked up through the owner's own tokens, so someone else's id is a 404.
        $request->user()->tokens()->whereKey($token)->firstOrFail()->delete();

        return response()->noContent();
    }

    public function destroyOthers(Request $request): Response
    {
        $request->user()->tokens()->whereKeyNot($request->user()->currentAccessToken()->getKey())->delete();

        return response()->noContent();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\NewAccessToken;
use Modules\Identity\Http\Requests\ApiLoginRequest;
use Modules\Identity\Http\Requests\ApiRegisterRequest;
use Modules\Identity\Models\User;

class AuthTokenController extends Controller
{
    /** A lost phone should not leave an unbounded trail of live tokens; the oldest go first. */
    private const MAX_TOKENS = 10;

    public function login(ApiLoginRequest $request): JsonResponse
    {
        $user = $request->authenticateWithoutSession();

        return $this->tokenResponse($user, $request->validated('device_name'));
    }

    public function register(ApiRegisterRequest $request): JsonResponse
    {
        $user = User::create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => Hash::make($request->validated('password')),
        ]);

        event(new Registered($user));

        return $this->tokenResponse($user, $request->validated('device_name'), status: 201);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('Signed out.')]);
    }

    private function tokenResponse(User $user, string $deviceName, int $status = 200): JsonResponse
    {
        $minutes = config('sanctum.expiration');
        $token = $user->createToken($deviceName, ['*'], $minutes ? now()->addMinutes((int) $minutes) : null);

        $user->tokens()->whereKey($user->tokens()->latest('id')->pluck('id')->slice(self::MAX_TOKENS))->delete();

        return response()->json($this->payload($token), $status);
    }

    /**
     * @return array{token: string, token_type: string, expires_at: string|null}
     */
    private function payload(NewAccessToken $token): array
    {
        return [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
        ];
    }
}

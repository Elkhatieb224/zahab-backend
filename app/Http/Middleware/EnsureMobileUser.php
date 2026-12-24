<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureMobileUser
{
    public function handle(Request $request, Closure $next, ?string $actor = null): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json([
                'error' => [
                    'code' => 'unauthenticated',
                    'message' => 'Mobile token required',
                ],
            ], 401);
        }

        if (! $user->isActive()) {
            return response()->json([
                'error' => [
                    'code' => 'account_inactive',
                    'message' => 'Account inactive',
                ],
            ], 403);
        }

        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken && $token->exists) {
            $expected = 'mobile:v'.(int) $user->token_version;
            if ($token->name !== $expected && $token->name !== 'mobile') {
                return response()->json([
                    'error' => [
                        'code' => 'token_revoked',
                        'message' => 'Access token is no longer valid',
                    ],
                ], 401);
            }
            if ($token->expires_at && $token->expires_at->isPast()) {
                return response()->json([
                    'error' => [
                        'code' => 'unauthenticated',
                        'message' => 'Token expired',
                    ],
                ], 401);
            }
        }

        if ($actor !== null && $user->actor_type !== $actor) {
            return response()->json([
                'error' => [
                    'code' => 'forbidden',
                    'message' => ucfirst($actor).' token required',
                ],
            ], 403);
        }

        return $next($request);
    }
}

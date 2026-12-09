<?php

namespace App\Http\Middleware;

use App\Models\AdminUser;
use App\Services\Auth\AdminAuthenticator;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminApiActor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->adminFromBearer($request);

        if (! $user instanceof AdminUser) {
            return response()->json([
                'error' => [
                    'code' => 'unauthenticated',
                    'message' => 'Admin token required',
                ],
            ], 401);
        }

        $request->setUserResolver(fn () => $user);

        if (! $user->isActive() || $user->isLocked()) {
            return response()->json([
                'error' => [
                    'code' => 'account_inactive',
                    'message' => 'Admin account is not active',
                ],
            ], 401);
        }

        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $expected = app(AdminAuthenticator::class)->tokenName($user);
            if ($token->name !== $expected) {
                return response()->json([
                    'error' => [
                        'code' => 'token_revoked',
                        'message' => 'Access token is no longer valid',
                    ],
                ], 401);
            }
        }

        Auth::guard('admin')->setUser($user);

        return $next($request);
    }

    private function adminFromBearer(Request $request): ?AdminUser
    {
        $plain = $request->bearerToken();
        if (! is_string($plain) || $plain === '') {
            return null;
        }

        $accessToken = PersonalAccessToken::findToken($plain);
        if (! $accessToken || ($accessToken->expires_at && $accessToken->expires_at->isPast())) {
            return null;
        }

        $admin = $accessToken->tokenable;
        if (! $admin instanceof AdminUser) {
            return null;
        }

        return $admin->withAccessToken($accessToken);
    }
}

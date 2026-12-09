<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AdminAuthException;
use App\Services\Auth\AdminAuthenticator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    use ApiResponses;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AdminAuthenticator $authenticator,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'admin-api-login:'.strtolower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return $this->error('rate_limited', 'Too many attempts', 429);
        }

        try {
            $admin = $this->authenticator->verify($data['email'], $data['password']);
        } catch (AdminAuthException $exception) {
            RateLimiter::hit($key, 900);

            return $this->error($exception->errorCode, $exception->getMessage(), $exception->httpStatus);
        }

        RateLimiter::clear($key);
        $token = $this->authenticator->issueToken($admin);

        $this->audit->log(
            action: 'admin.api.login',
            entityType: 'admin_user',
            entityId: (string) $admin->id,
            actorAdminId: $admin->id,
        );

        return $this->ok([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => AdminAuthenticator::ACCESS_MINUTES * 60,
            'admin' => [
                'id' => $admin->id,
                'email' => $admin->email,
                'display_name' => $admin->display_name,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var \App\Models\AdminUser|null $admin */
        $admin = $request->user();
        $token = $admin?->currentAccessToken();

        if ($token instanceof \Laravel\Sanctum\PersonalAccessToken) {
            $token->delete();
        } elseif ($admin) {
            $admin->tokens()->delete();
        }

        if ($admin) {
            $this->audit->log(
                action: 'admin.api.logout',
                entityType: 'admin_user',
                entityId: (string) $admin->id,
                actorAdminId: $admin->id,
            );
        }

        return $this->ok(['logged_out' => true]);
    }
}

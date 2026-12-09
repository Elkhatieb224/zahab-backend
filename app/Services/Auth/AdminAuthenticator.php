<?php

namespace App\Services\Auth;

use App\Models\AdminLoginLog;
use App\Models\AdminUser;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Request;

class AdminAuthenticator
{
    public const ACCESS_MINUTES = 15;

    public const LOCK_MINUTES = 15;

    public const MAX_FAILURES = 5;

    public const IDLE_SECONDS = 1800;

    public const SESSION_TOKEN_VERSION = 'admin_token_version';

    public const SESSION_LAST_ACTIVITY = 'admin_last_activity';

    public function __construct(private readonly AuditLogger $audit) {}

    public function verify(string $email, string $password): AdminUser
    {
        $admin = AdminUser::query()->where('email', $email)->first();

        if ($admin && $admin->isLocked()) {
            $this->logEvent($admin->id, $email, 'locked');
            throw new AdminAuthException('account_locked', 'Account temporarily locked', 401);
        }

        if (! $admin || ! Hash::check($password, (string) $admin->password)) {
            if ($admin && $this->registerFailure($admin)) {
                $this->logEvent($admin->id, $email, 'locked');
                throw new AdminAuthException('account_locked', 'Account temporarily locked', 401);
            }

            $this->logEvent($admin?->id, $email, 'login_failed');
            throw new AdminAuthException('invalid_credentials', 'Invalid credentials', 401);
        }

        if (! $admin->isActive()) {
            $this->logEvent($admin->id, $email, 'login_failed');
            throw new AdminAuthException('account_inactive', 'Admin account is not active', 401);
        }

        $admin->forceFill([
            'failed_login_count' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
        ])->save();

        $this->logEvent($admin->id, $email, 'login_ok');

        return $admin->refresh();
    }

    public function recordLogout(?AdminUser $admin): void
    {
        if (! $admin) {
            return;
        }

        $this->logEvent($admin->id, $admin->email, 'logout');
    }

    public function issueToken(AdminUser $admin): string
    {
        $token = $admin->createToken(
            $this->tokenName($admin),
            ['admin'],
            now()->addMinutes(self::ACCESS_MINUTES),
        );

        return $token->plainTextToken;
    }

    public function tokenName(AdminUser $admin): string
    {
        return 'admin-api:v'.$admin->token_version;
    }

    private function registerFailure(AdminUser $admin): bool
    {
        $count = (int) $admin->failed_login_count + 1;

        if ($count >= self::MAX_FAILURES) {
            $admin->forceFill([
                'failed_login_count' => 0,
                'locked_until' => now()->addMinutes(self::LOCK_MINUTES),
            ])->save();

            $this->audit->log(
                action: 'admin.lock',
                entityType: 'admin_user',
                entityId: (string) $admin->id,
                reason: '5 failed logins',
                actorAdminId: null,
            );

            return true;
        }

        $admin->forceFill(['failed_login_count' => $count])->save();

        return false;
    }

    private function logEvent(?int $adminId, string $email, string $event): void
    {
        try {
            AdminLoginLog::query()->create([
                'admin_user_id' => $adminId,
                'email' => $email,
                'event' => $event,
                'ip' => Request::ip(),
                'user_agent' => substr((string) Request::userAgent(), 0, 255),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Never block auth if table hasn't migrated yet in an isolated unit test
        }
    }
}

<?php

namespace App\Http\Middleware;

use App\Services\Auth\AdminAuthenticator;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = auth('admin')->user();

        if (! $admin || ! $admin->isActive() || $admin->isLocked()) {
            return $this->reject($request, 'account_inactive', 'Admin account is not active', 'الحساب غير نشط أو مقفل مؤقتًا.');
        }

        if ($request->hasSession() && $request->session()->has(AdminAuthenticator::SESSION_TOKEN_VERSION)) {
            $sessionVersion = (int) $request->session()->get(AdminAuthenticator::SESSION_TOKEN_VERSION);
            if ($sessionVersion !== (int) $admin->token_version) {
                return $this->reject($request, 'token_revoked', 'Session is no longer valid', 'انتهت صلاحية الجلسة. سجّل الدخول من جديد.');
            }
        }

        if ($request->hasSession() && $request->session()->has(AdminAuthenticator::SESSION_LAST_ACTIVITY)) {
            $last = (int) $request->session()->get(AdminAuthenticator::SESSION_LAST_ACTIVITY);
            if (now()->timestamp - $last >= AdminAuthenticator::IDLE_SECONDS) {
                return $this->reject($request, 'idle_timeout', 'Session expired', 'انتهت الجلسة بسبب الخمول.');
            }
            $request->session()->put(AdminAuthenticator::SESSION_LAST_ACTIVITY, now()->timestamp);
        }

        return $next($request);
    }

    private function reject(Request $request, string $code, string $message, string $webMessage): Response
    {
        auth('admin')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'error' => [
                    'code' => $code,
                    'message' => $message,
                ],
            ], 401);
        }

        return redirect()->route('admin.login')->withErrors([
            'email' => $webMessage,
        ]);
    }
}
